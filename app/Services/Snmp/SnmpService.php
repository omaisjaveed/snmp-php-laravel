<?php

namespace App\Services\Snmp;

use App\Models\Device;
use SNMP;

/**
 * Reusable SNMP communication service built on the native PHP snmp extension.
 *
 * Supports SNMPv1, v2c and v3 (auth/priv), GET/WALK operations,
 * configurable timeouts and clean error handling. Credentials are taken
 * from the (encrypted) device model and never logged.
 */
class SnmpService
{
    public const OID_SYS_DESCR = '1.3.6.1.2.1.1.1.0';
    public const OID_SYS_OBJECT_ID = '1.3.6.1.2.1.1.2.0';
    public const OID_SYS_UPTIME = '1.3.6.1.2.1.1.3.0';
    public const OID_SYS_CONTACT = '1.3.6.1.2.1.1.4.0';
    public const OID_SYS_NAME = '1.3.6.1.2.1.1.5.0';
    public const OID_SYS_LOCATION = '1.3.6.1.2.1.1.6.0';

    public const IF_TABLE = '1.3.6.1.2.1.2.2';

    /**
     * Result wrapper so callers never deal with raw SNMP exceptions.
     */
    public static function createForDevice(Device $device, int $timeoutSeconds = 2, int $retries = 1): self
    {
        return new self(
            $device->ip_address,
            $device->snmp_version,
            $device->snmp_port,
            $device->snmp_community,
            $device->snmp_v3_username,
            $device->snmp_v3_auth_protocol,
            $device->snmp_v3_auth_password,
            $device->snmp_v3_priv_protocol,
            $device->snmp_v3_priv_password,
            $timeoutSeconds,
            $retries
        );
    }

    public function __construct(
        protected string $host,
        protected int $version = 2,
        protected int $port = 161,
        protected ?string $community = null,
        protected ?string $v3Username = null,
        protected ?string $v3AuthProtocol = null,
        protected ?string $v3AuthPassword = null,
        protected ?string $v3PrivProtocol = null,
        protected ?string $v3PrivPassword = null,
        protected int $timeoutSeconds = 2,
        protected int $retries = 1
    ) {
    }

    /**
     * Open a configured SNMP session or throw SnmpException subclass.
     */
    public function session(): SNMP
    {
        $versionConstant = match ($this->version) {
            1 => SNMP::VERSION_1,
            3 => SNMP::VERSION_3,
            default => SNMP::VERSION_2C,
        };

        $session = new SNMP(
            $versionConstant,
            $this->buildHostname(),
            $this->version === 3 ? ($this->v3Username ?? '') : ($this->community ?? ''),
            $this->timeoutSeconds * 1_000_000, // microseconds
            $this->retries
        );

        $session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
        $session->exceptions_enabled = SNMP::ERRNO_ANY;
        $session->quick_print = true;
        $session->valueretrieval = SNMP_VALUE_PLAIN;

        if ($this->version === 3) {
            $secLevel = 'noAuthNoPriv';
            if ($this->v3AuthProtocol && $this->v3PrivProtocol) {
                $secLevel = 'authPriv';
            } elseif ($this->v3AuthProtocol) {
                $secLevel = 'authNoPriv';
            }

            $session->setSecurity(
                $secLevel,
                strtolower((string) $this->v3AuthProtocol),   // md5|sha|sha256|sha512
                (string) $this->v3AuthPassword,
                strtolower((string) $this->v3PrivProtocol),   // des|aes|aes192|aes256
                (string) $this->v3PrivPassword
            );
        }

        return $session;
    }

    /**
     * PHP SNMP hostname format: "host:port" for IPv4, "udp6:[addr]:port" for IPv6.
     */
    protected function buildHostname(): string
    {
        if (filter_var($this->host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return "udp6:[{$this->host}]:{$this->port}";
        }

        return "{$this->host}:{$this->port}";
    }

    /**
     * GET a single OID. Returns ['ok' => true, 'value' => string] or ['ok' => false, 'error' => string].
     */
    public function get(string $oid): array
    {
        try {
            $session = $this->session();
            $result = $session->get($oid);

            if ($result === false) {
                return ['ok' => false, 'error' => 'SNMP GET returned no value.'];
            }

            return ['ok' => true, 'value' => $this->stringify($result)];
        } catch (\SNMPException $e) {
            return ['ok' => false, 'error' => $this->humanizeError($e->getMessage())];
        } catch (\ErrorException $e) {
            return ['ok' => false, 'error' => $this->humanizeError($e->getMessage())];
        } finally {
            isset($session) && $session->close();
        }
    }

    /**
     * GET multiple OIDs at once. Returns ['ok' => true, 'values' => [oid => value]] on success.
     */
    public function getMany(array $oids): array
    {
        try {
            $session = $this->session();
            $result = $session->get($oids);

            if ($result === false) {
                return ['ok' => false, 'error' => 'SNMP GET returned no value.'];
            }

            $values = [];
            foreach ($result as $returnedOid => $value) {
                $values[ltrim($returnedOid, '.')] = $this->stringify($value);
            }

            return ['ok' => true, 'values' => $values];
        } catch (\SNMPException $e) {
            return ['ok' => false, 'error' => $this->humanizeError($e->getMessage())];
        } catch (\ErrorException $e) {
            return ['ok' => false, 'error' => $this->humanizeError($e->getMessage())];
        } finally {
            isset($session) && $session->close();
        }
    }

    /**
     * WALK an OID subtree. Returns ['ok' => true, 'values' => [fullOid => value]] on success.
     */
    public function walk(string $oid, int $maxRepetitions = 20): array
    {
        try {
            $session = $this->session();
            $result = $session->walk($oid, false, $maxRepetitions);

            if ($result === false) {
                return ['ok' => false, 'error' => 'SNMP WALK returned no value.'];
            }

            $values = [];
            foreach ($result as $returnedOid => $value) {
                // PHP returns OIDs with a leading dot; normalize so callers
                // can look values up by the same OIDs they requested.
                $values[ltrim($returnedOid, '.')] = $this->stringify($value);
            }

            return ['ok' => true, 'values' => $values];
        } catch (\SNMPException $e) {
            return ['ok' => false, 'error' => $this->humanizeError($e->getMessage())];
        } catch (\ErrorException $e) {
            return ['ok' => false, 'error' => $this->humanizeError($e->getMessage())];
        } finally {
            isset($session) && $session->close();
        }
    }

    /**
     * Fetch standard MIB-II system group information.
     *
     * Note: PHP's SNMP extension re-keys multi-OID GET results by OID string,
     * so we map them back to logical names ourselves.
     */
    public function getSystemInfo(): array
    {
        $map = [
            self::OID_SYS_DESCR => 'description',
            self::OID_SYS_OBJECT_ID => 'object_id',
            self::OID_SYS_UPTIME => 'uptime_ticks',
            self::OID_SYS_NAME => 'name',
            self::OID_SYS_LOCATION => 'location',
        ];

        $result = $this->getMany(array_keys($map));

        if (! $result['ok']) {
            return $result;
        }

        $system = [];
        foreach ($map as $oid => $key) {
            $system[$key] = $result['values'][$oid] ?? null;
        }

        $system['uptime_ticks'] = is_numeric($system['uptime_ticks'])
            ? (int) $system['uptime_ticks']
            : null;

        return ['ok' => true, 'system' => $system];
    }

    /**
     * Quick reachability + credential check used by the "Test Connection" button.
     */
    public function testConnection(): array
    {
        $system = $this->getSystemInfo();

        if (! $system['ok']) {
            return ['ok' => false, 'error' => $system['error']];
        }

        return ['ok' => true, 'system' => $system['system']];
    }

    protected function stringify($value): string
    {
        if (is_string($value)) {
            return rtrim($value);
        }

        if (is_array($value)) {
            return trim(implode(' ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $value)));
        }

        return (string) $value;
    }

    /**
     * Turn native SNMP error strings into admin-friendly messages
     * without leaking community strings or passwords.
     */
    protected function humanizeError(string $raw): string
    {
        $raw = strtolower($raw);

        return match (true) {
            str_contains($raw, 'no response') || str_contains($raw, 'timeout')
                => "No response from {$this->host}:{$this->port}. Device unreachable, wrong port, or firewall blocking UDP.",
            str_contains($raw, 'authorization error') || str_contains($raw, 'authentication')
                => 'SNMP authorization failed. Check community string / SNMPv3 credentials.',
            str_contains($raw, 'no such object') || str_contains($raw, 'no such name')
                => 'OID not supported by this device (No Such Object).',
            str_contains($raw, 'unknown user name')
                => 'SNMPv3 username not recognized by the device.',
            str_contains($raw, 'wrong digest')
                => 'SNMPv3 authentication password is incorrect (wrong digest).',
            default => 'SNMP error: '.preg_replace('/(?:snmp_|community|password|auth)[^\s]*/i', '***', $raw),
        };
    }
}
