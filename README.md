<div align="center">

# 🔌 SNMP Network Monitoring System

**Real-time network device monitoring — CPU, Memory, Interfaces, Traffic & Alerts**

Built with Laravel 12 · Native PHP SNMP · MariaDB/MySQL · Chart.js · Bootstrap 5

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://php.net)
[![SNMP](https://img.shields.io/badge/SNMP-v1%20%2F%20v2c%20%2F%20v3-8A2BE2?style=for-the-badge)](https://en.wikipedia.org/wiki/Simple_Network_Management_Protocol)
[![License](https://img.shields.io/badge/License-MIT-green?style=for-the-badge)]()

</div>

---

## 📖 What Is This?

A production-style **network monitoring dashboard** that polls your routers, switches and servers over the **real SNMP protocol** — no mocked data, no random numbers. Every value you see on the dashboard was actually fetched from a live device.

> 💡 **Zero-fake-data guarantee** — devices that are offline stay offline, thresholds fire real alerts, and charts are built from real poll history stored in your database.

### ✨ Features

| Category | What You Get |
|---|---|
| 🖥️ **Device Monitoring** | Availability, CPU %, Memory %, response time — polled automatically every 30s / 1m / 5m / 10m |
| 🌐 **Interface Traffic** | Per-interface in/out rate (Mbps), totals, errors, discards, speed, MAC, 32/64-bit counter rollover handling |
| 🚨 **Smart Alerts** | `device_down`, `device_up`, `cpu_high`, `memory_high`, `interface_down/up` — with occurrence dedup + auto-resolve |
| 📊 **History & Charts** | CPU/Memory trend charts (Chart.js), full monitoring history per device |
| 🔐 **Security** | Encrypted SNMP credentials, private-network-only validation (CIDR), rate-limited admin login |
| 🧪 **SNMP Simulator** | Included Node.js simulator (Cisco/Linux/Windows agents, v2c + v3) for full end-to-end testing |
| 👥 **Multi-admin** | Role-based admin area, force-change password on first login |
| 📈 **Scales** | Handles counter resets, 64-bit wrap, profile-based OID mapping per device type |

---

## 🏗️ How It Works

```
┌─────────────────┐   every 30s    ┌──────────────────┐   queue   ┌───────────────────┐
│  Scheduler      │ ─────────────▶ │ monitor:dispatch │ ────────▶ │ MonitorDeviceJob  │
│  (schedule:work)│                │   -due           │           │ (one per device,  │
└─────────────────┘                └──────────────────┘           │  lock-guarded)    │
                                                                  └─────────┬─────────┘
                                          ┌───────────────────────────────────┤
                                          ▼                                   ▼
                                ┌──────────────────┐              ┌─────────────────────┐
                                │  SNMP GET/WALK   │              │   AlertService      │
                                │  (php snmp ext)  │              │  thresholds, state  │
                                └────────┬─────────┘              └──────────┬──────────┘
                                         ▼                                   ▼
                                ┌──────────────────┐              ┌─────────────────────┐
                                │  MySQL records   │              │  Alerts + interface │
                                │  (poll history)  │              │  down/up events     │
                                └────────┬─────────┘              └──────────┬──────────┘
                                         ▼                                   ▼
                                ┌──────────────────────────────────────────────────────┐
                                │   Dashboard · Device Details · Charts · Alerts page  │
                                └──────────────────────────────────────────────────────┘
```

**Duplicate-poll protection:** each job holds a per-device cache lock (`monitor:device:{id}`), and a freshness guard skips polls recorded within half the polling interval — even if locks expire while a job sits in the queue.

---

## 📸 Screenshots

**Dashboard — live overview, device status history, recent alerts**

<img src="docs/screenshots/dashboard.png" width="900" alt="Dashboard">

**Devices — inventory with live status, interval, monitoring toggles**

<img src="docs/screenshots/devices.png" width="900" alt="Devices">

**Device Details — real CPU/Memory gauges, system info pulled over SNMP**

<img src="docs/screenshots/device-detail.png" width="900" alt="Device detail">

**Monitoring History — CPU/Memory trend chart + poll records**

<img src="docs/screenshots/device-history.png" width="900" alt="Monitoring history">

**Interfaces — per-interface traffic, errors, MAC**

<img src="docs/screenshots/device-interfaces.png" width="900" alt="Interfaces">

**Alerts — severity filters, acknowledge/resolve actions**

<img src="docs/screenshots/alerts.png" width="900" alt="Alerts">

**Add Device — register a real device with Test Connection**

<img src="docs/screenshots/add-device.png" width="900" alt="Add device">

<details>
<summary>🔐 Login screen</summary>

<img src="docs/screenshots/login.png" width="600" alt="Login">

</details>

---

## 🚀 Quick Start

### Requirements

| Software | Version |
|---|---|
| PHP | 8.2+ with **snmp** extension enabled (`extension=snmp` in `php.ini`) |
| Composer | 2.x |
| Node.js | 16+ (only for the bundled simulator) |
| Database | MySQL / MariaDB |

### 1. Install

```bash
git clone https://github.com/omaisjaveed/snmp-php-laravel.git
cd snmp-php-laravel

composer install

# create the database (or let migrate do it)
mysql -u root -e "CREATE DATABASE IF NOT EXISTS snmp_monitoring CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# configure
copy .env.example .env        # (Windows)  |  cp .env.example .env  (Linux/Mac)
php artisan key:generate
```

> ✏️ In `.env` set `QUEUE_CONNECTION=database` and `CACHE_STORE=database` (required for job locks & one-server scheduling).

### 2. Migrate + Seed

```bash
php artisan migrate --seed
```

Seeds: admin user, 3 device profiles (Linux / Cisco / Windows OID maps) and 5 simulated devices.

**Default admin login** → `admin@example.com` / `admin123`

### 3. Start the SNMP Simulator (for testing)

```bash
cd snmp-simulator
npm install
node simulator.js        # spawns 5 SNMP agents on 127.0.0.1:10161–10561
```

The simulator emulates real devices — CPU/memory values fluctuate, interfaces carry traffic, and **Test Router 1 is intentionally dead** to demonstrate down-alerts.

### 4. Run the App + Monitoring Pipeline

| Terminal | Command | What It Does |
|---|---|---|
| 1 | `php artisan serve` | Web dashboard → http://127.0.0.1:8000 |
| 2 | `php artisan queue:work` | Processes monitor jobs (retries, backoff, timeouts) |
| 3 | `php artisan schedule:work` | Fires the dispatcher every 30 seconds |

Login, open **Dashboard** — devices will go online within one minute. 🎉

---

## 📱 Adding Your Real Devices

### Step-by-step

1. Login → **Devices → Add Device**
2. Fill in:

| Field | Example | Notes |
|---|---|---|
| Name | `Core Router 01` | anything you like |
| Host / IP | `192.168.1.1` | must be a **private network** (RFC1918/CIDR-validated) |
| SNMP Version | `2c` or `3` | v3 fields appear when you pick v3 |
| Community / Credentials | `public` | v2c community or v3 user + SHA/AES passwords |
| Device Profile | `Cisco IOS (CPU/MEM)` | decides **which OIDs** to poll — see below |
| Poll Interval | `1m` | 30s / 1m / 5m / 10m |
| CPU / Memory Threshold | `80` % | alert fires above this |

3. Click **Test Connection** — a live SNMP GET runs against the device and shows its real `sysName`/`sysDescr` before you save
4. Save → monitoring starts on the next scheduler tick

### Enable SNMP on Common Devices

| Vendor | Where | Example |
|---|---|---|
| **Cisco IOS** | `conf t` | `snmp-server community MyStr RO` |
| **MikroTik** | `/snmp` menu | `set enabled=yes community=MyStr` |
| **Ubiquiti UniFi** | Settings → System | Enable SNMP v2c |
| **Windows** | Server Manager → Add Feature | **SNMP Service**, then set community in its properties |
| **Linux (net-snmp)** | `apt install snmpd` | community in `/etc/snmp/snmpd.conf` |

### Device Profiles — OID Mapping

Profiles tell the collector *which OIDs to read*. Three seeded profiles cover the common cases:

| Profile | CPU Source | Memory Source |
|---|---|---|
| **Linux Server (net-snmp)** | UCD `ssCpuIdle` (inverted) | `memTotalReal` + `memAvailReal` |
| **Cisco IOS (CPU/MEM)** | CISCO-PROCESS-MIB `cpmCPUTotal5minRev` (walked, averaged) | CISCO-MEMORY-POOL-MIB used + free |
| **Windows Server (HOST-RESOURCES)** | HR-PROCESSOR LOAD (walked, averaged) | HR-STORAGE used + total |

You can add your own profiles in the admin area with this JSON schema:

```jsonc
// cpu_oids — tried in order until one returns a number
[
  { "oid": "1.3.6.1.4.1.2021.11.11.0", "label": "CPU idle", "inverse": true },  // 100 - idle = usage
  { "oid": "1.3.6.1.4.1.9.9.109.1.1.1.1.7.1", "label": "CPU 5min", "multi_value": true } // walk + average
]

// memory_oids — role-tagged; collector derives used% from any sane combination
[
  { "oid": "1.3.6.1.4.1.2021.4.5.0", "role": "total", "unit": "kb" },
  { "oid": "1.3.6.1.4.1.2021.4.6.0", "role": "avail", "unit": "kb" }
]
```

---

## 🚨 Alerting Logic

| Event | Severity | Behavior |
|---|---|---|
| Device unreachable | 🔴 critical | New `device_down` alert; ongoing issue **bumps `occurrence_count`** instead of duplicating |
| Device returns | 🟢 info | Down alert auto-resolves + `device_up` info alert |
| CPU > threshold | 🟡 warning | Dedup'd `cpu_high` with latest reading in message |
| Memory > threshold | 🟡 warning | Dedup'd `memory_high` |
| Interface down | 🔴 critical | Per-interface `interface_down` |
| Interface up | 🟢 info | Resolves the down alert |

All alerts are manageable on the **Alerts** page — filter by state/type/severity/device, acknowledge or resolve with one click.

---

## 🔐 Security

- SNMP community strings and v3 passwords are **encrypted at rest** (`encrypted` cast)
- Host validation accepts **only private networks** (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `127.0.0.0/8`) — never arbitrary internet IPs
- All admin routes behind `auth` middleware + rate-limited login
- SNMP errors are humanized **without leaking credentials** into logs

---

## 🧩 Project Structure

```
app/
├── Jobs/MonitorDeviceJob.php          # queued poll job (locks, retries, freshness guard)
├── Services/
│   ├── Snmp/SnmpService.php           # thin wrapper over PHP snmp ext (v1/v2c/v3)
│   └── Monitoring/
│       ├── MetricCollector.php        # CPU/memory collection + profile parsing
│       ├── InterfaceCollector.php     # ifTable/ifXTable rates + rollover math
│       └── AlertService.php           # threshold + availability alert state machine
└── Console/Commands/MonitorDispatchDue.php

snmp-simulator/simulator.js            # Node net-snmp agent bank (5 devices)
resources/views/devices/show.blade.php # details + charts + interfaces + history
DEPLOYMENT.md                          # production deployment guide
```

---

## 🛠️ Troubleshooting

| Symptom | Fix |
|---|---|
| Devices never polled | Is `queue:work` running? Is `schedule:work` running? |
| "No suitable response from remote host" | Wrong community/version, or firewall blocks UDP 161 |
| Table walk returns `noaccess` (simulator) | Agent column lacks `maxAccess: read-only` — fixed in this repo's simulator |
| Scheduler log timeout (Windows) | Don't add `->runInBackground()` on Windows — kept out of `routes/console.php` |
| Login loop | Confirm `SESSION_DRIVER=database` and the sessions table exists |

More production guidance (Nginx, Supervisor, VPN-only SNMP) → **[DEPLOYMENT.md](DEPLOYMENT.md)**

---

## 🧾 Tech Stack

`Laravel 12` · `PHP 8.2 snmp extension` · `MariaDB` · `Bootstrap 5.3` · `Chart.js 4` · `Node net-snmp` (simulator)

---

<div align="center">

**Built as a real-world SNMP monitoring system — every number on screen came from a live poll.**

</div>
