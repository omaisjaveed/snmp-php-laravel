# SNMP Network Monitoring System — Setup & Deployment Guide

## Overview

Laravel 12 + PHP 8.2 SNMP monitoring dashboard. Real SNMP polling (no synthetic data), background queue workers, scheduler-driven monitoring, alert management, and traffic accounting for network interfaces.

## 1. Requirements

- PHP >= 8.2 with the following extensions: `snmp`, `pdo_mysql`, `openssl`, `mbstring`, `fileinfo`, `bcmath`, `redis` (optional)
  - On XAMPP (Windows): enable `extension=snmp` in `php.ini`, then restart Apache/CLI PHP
- MySQL / MariaDB 10.4+
- Composer 2, Node.js (only for the SNMP simulator)
- Laravel 12.x

## 2. Installation

```bash
git clone <repo> snmp-laravel
cd snmp-laravel
composer install
copy .env.example .env
php artisan key:generate
```

Configure `.env`:

```ini
APP_URL=http://localhost/snmp-laravel/public
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=snmp_monitoring
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
```

Migrate + seed (admin user: `admin@example.com` / `admin123`, 3 device profiles, 3 simulated devices):

```bash
php artisan migrate --seed
```

## 3. SNMP Simulator

Node.js-based multi-agent simulator lives in `snmp-simulator/` (real SNMP agent sockets — Laravel talks to it over real SNMP).

```bash
cd snmp-simulator
npm install
node simulator.js
```

Defaults: 4 agents on `127.0.0.1` ports `10161/10261/10361/10561`.
Edit `snmp-simulator/devices.json` to change devices, SNMP versions, credentials, interface counts, CPU/memory baselines, and live counters. Ports can be remapped in `devices.json` without code changes.

Registered simulator devices (seeded):

| Name | IP | Port | Version | Credentials | Profile |
|---|---|---|---|---|---|
| Core Router 01 | 127.0.0.1 | 10161 | v2c | simpublic | Cisco IOS |
| Access Switch 02 | 127.0.0.1 | 10261 | v2c | simpublic | Cisco IOS |
| Office Server 03 | 127.0.0.1 | 10361 | v3 | simuser / sha / aes | Linux net-snmp |
| Test Lab Router | 127.0.0.1 | 10561 | v2c | simpublic | Cisco IOS |

## 4. Running the Monitoring Pipeline

Two long-running processes are required:

```bash
php artisan queue:work database --tries=3 --timeout=120   # polls devices, stores records
php artisan schedule:work                                  # fires monitor:dispatch-due every 30s
```

- `monitor:dispatch-due` finds devices whose `monitoring_interval_seconds` (30/60/300/600) has elapsed and dispatches `MonitorDeviceJob`.
- Duplicate prevention: a per-device cache lock (`monitor:device:{id}`) + a freshness guard in the job skip overlapping polls.
- Each poll: SNMP system info + CPU/memory (profile OIDs) + ifTable interfaces → `monitoring_records`, `network_interfaces`, `interface_metrics` → alerts evaluated.

Production (Linux): use Supervisor for `queue:work` and system cron `* * * * * php artisan schedule:run >> /dev/null 2>&1`.

## 5. Device Profiles (OID mapping)

`device_profiles` map vendor OID syntax to the collector:

```json
{
  "cpu_oids":    [{"oid": "1.3.6.1.4.1.2021.11.11.0", "label": "CPU idle", "inverse": true}],
  "memory_oids": [{"oid": "1.3.6.1.4.1.2021.4.5.0", "role": "total", "unit": "kb"},
                   {"oid": "1.3.6.1.4.1.2021.4.6.0", "role": "avail", "unit": "kb"}]
}
```

- `inverse` — OID reports idle %, so usage = 100 - value (net-snmp).
- `multi_value` — WALK the OID and average (dynamic CPU tables).
- `scale` — multiply raw value.
- Memory roles: `total`, `used`, `free`, `avail`; units: `bytes`, `kb`, `mb`.

Seeded profiles: Linux (net-snmp/UCD), Cisco IOS (cpmCPUTotal + ciscoMemoryPool), Windows (HOST-RESOURCES hrProcessorLoad + hrStorage).

## 6. Real Router/Switch Integration

1. Ensure the device is reachable from the monitoring host (ping first).
2. On the device (Cisco example):
   ```
   snmp-server community <READONLY_STRING> RO
   snmp-server location <site>
   ```
3. Register the device in the app: IP, SNMP version/port (default 161), community or v3 user/priv, profile, interval, thresholds.
4. Click **Test Connection** — walks `sysDescr`/`sysName` to verify. Save only after success.
5. For SNMPv3, prefer SHA/AES (v3 is supported end-to-end).

## 7. Security

- SNMP credentials are stored **encrypted** (`encrypted` cast) and never rendered in views.
- All admin routes require auth + admin middleware; login is rate-limited.
- Device IPs must fall inside authorized networks (`config/monitoring.allowed_networks` — private ranges only by default) to prevent arbitrary host scanning.
- SNMP timeouts (2s x 1 retry default) are enforced per-request.
- Never expose SNMP (161/udp) to the public internet; restrict ACLs on devices to the monitoring host.

## 8. Production Deployment

1. Server on a **trusted network** (office LAN/VPN). If the app is hosted outside the office, connect via VPN or run an office-side agent; never open SNMP ports publicly.
2. Use HTTPS (reverse proxy or web server TLS), set `APP_ENV=production`, `APP_DEBUG=false`.
3. Run a real web stack (Nginx/Apache + PHP-FPM); point the docroot to `public/`.
4. Supervisor config example:
   ```ini
   [program:snmp-queue]
   command=php /var/www/snmp-laravel/artisan queue:work database --tries=3 --timeout=120
   autostart=true
   autorestart=true
   user=www-data
   ```
5. Cron for the scheduler (Linux):
   ```
   * * * * * cd /var/www/snmp-laravel && php artisan schedule:run >> /dev/null 2>&1
   ```
6. Optimize: `php artisan config:cache && php artisan route:cache && php artisan view:cache`.

## 9. Troubleshooting

- **Devices all unreachable** — check the simulator is running (`node simulator.js`), ports match the device records.
- **`The payload is invalid` on credentials** — a device row was written bypassing Eloquent (plain text in an encrypted column). Re-save the credential via the UI.
- **Scheduler stuck on "No scheduled commands are ready to run"** — stale mutex after a crash; clear `cache` + `cache_locks` tables (or `php artisan cache:clear`).
- **Windows + `schedule:work`** — avoid `runInBackground()` on schedule entries (ProcessTimedOutException on Windows); dispatch is fast and runs inline.
- **Interface rates look wrong once** — expected after counter resets; the collector self-corrects on the next sample.
