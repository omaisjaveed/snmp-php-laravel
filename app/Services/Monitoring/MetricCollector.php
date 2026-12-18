<?php

namespace App\Services\Monitoring;

use App\Models\Device;
use App\Models\DeviceProfile;
use App\Services\Snmp\SnmpService;

/**
 * Polls a single device over SNMP and normalizes the results into
 * monitoring metrics (availability, CPU %, memory usage).
 *
 * CPU/memory OIDs come from the device's DeviceProfile JSON columns so
 * vendor-specific MIBs are supported without code changes:
 *
 * CPU entry:  {oid, label, scale?, inverse?, multi_value?}
 *   - multi_value: WALK the OID and average all instances (per-CPU hosts)
 *   - inverse: value is "idle"; usage = 100 - value (e.g. ssCpuIdle)
 *
 * Memory entry: {oid, label, role: total|used|free|avail, unit?: bytes|kb|mb, scale?}
 *   - usage is derived from whichever roles the profile provides
 */
class MetricCollector
{
    /** Entry keys we accept for memory roles. */
    protected const MEMORY_ROLES = ['total', 'used', 'free', 'avail'];

    public function __construct(protected SnmpService $snmp)
    {
    }

    public static function forDevice(Device $device): self
    {
        return new self(SnmpService::createForDevice($device));
    }

    /**
     * Full poll of one device.
     *
     * Returns:
     *   ok=true  => system[], cpu_usage, memory_usage, memory_total_mb, memory_used_mb, response_time_ms
     *   ok=false => error, response_time_ms
     */
    public function collect(?DeviceProfile $profile): array
    {
        $startedAt = microtime(true);

        $system = $this->snmp->getSystemInfo();
        $elapsed = (int) round((microtime(true) - $startedAt) * 1000);

        if (! $system['ok']) {
            return [
                'ok' => false,
                'error' => $system['error'],
                'response_time_ms' => $elapsed,
            ];
        }

        $metrics = [
            'ok' => true,
            'system' => $system['system'],
            'response_time_ms' => $elapsed,
            'cpu_usage' => null,
            'memory_usage' => null,
            'memory_total_mb' => null,
            'memory_used_mb' => null,
        ];

        if ($profile !== null) {
            $metrics['cpu_usage'] = $this->collectCpuUsage($profile->cpu_oids ?? []);
            $metrics = array_merge($metrics, $this->collectMemory($profile->memory_oids ?? []));
        }

        return $metrics;
    }

    /**
     * Try each configured CPU OID in order; first successful one wins.
     */
    protected function collectCpuUsage(array $entries): ?float
    {
        foreach ($entries as $entry) {
            if (empty($entry['oid'])) {
                continue;
            }

            if (! empty($entry['multi_value'])) {
                $values = $this->numericWalkValues($entry['oid']);
                if ($values === null) {
                    continue;
                }
                $usage = array_sum($values) / count($values);
            } else {
                $raw = $this->readNumericOid($entry['oid']);
                if ($raw === null) {
                    continue;
                }
                $usage = $raw;
            }

            if (! empty($entry['scale'])) {
                $usage *= (float) $entry['scale'];
            }

            if (! empty($entry['inverse'])) {
                $usage = 100 - $usage;
            }

            return round(max(0.0, min(100.0, $usage)), 2);
        }

        return null;
    }

    /**
     * Read every memory OID, normalize to bytes, then derive usage:
     *   total + used            => used/total
     *   total + free|avail      => (total - free)/total
     *   used + free (no total)  => used/(used + free)
     */
    protected function collectMemory(array $entries): array
    {
        $bytes = [];

        foreach ($entries as $entry) {
            $role = strtolower((string) ($entry['role'] ?? ''));
            if (empty($entry['oid']) || ! in_array($role, self::MEMORY_ROLES, true)) {
                continue;
            }

            $value = $this->readNumericOid($entry['oid']);
            if ($value === null) {
                continue;
            }

            $unit = strtolower((string) ($entry['unit'] ?? 'bytes'));
            $multiplier = match ($unit) {
                'kb' => 1024.0,
                'mb' => 1024.0 * 1024.0,
                default => 1.0, // bytes
            };

            $bytes[$role] = $value * $multiplier * (float) ($entry['scale'] ?? 1);
        }

        $total = $bytes['total'] ?? null;
        $used = $bytes['used'] ?? null;
        $free = $bytes['free'] ?? $bytes['avail'] ?? null;

        if ($total !== null) {
            if ($used === null && $free !== null) {
                $used = max(0.0, $total - $free);
            }

            if ($used === null || $total <= 0) {
                return ['memory_usage' => null, 'memory_total_mb' => round($total / 1048576, 2), 'memory_used_mb' => null];
            }

            return [
                'memory_usage' => round(min(100.0, $used / $total * 100), 2),
                'memory_total_mb' => round($total / 1048576, 2),
                'memory_used_mb' => round($used / 1048576, 2),
            ];
        }

        if ($used !== null && $free !== null && ($used + $free) > 0) {
            $total = $used + $free;

            return [
                'memory_usage' => round($used / $total * 100, 2),
                'memory_total_mb' => round($total / 1048576, 2),
                'memory_used_mb' => round($used / 1048576, 2),
            ];
        }

        return ['memory_usage' => null, 'memory_total_mb' => null, 'memory_used_mb' => null];
    }

    /**
     * GET one OID and parse a number; returns null on any failure/non-numeric value.
     */
    protected function readNumericOid(string $oid): ?float
    {
        $result = $this->snmp->get($oid);

        if (! $result['ok'] || ! is_numeric($result['value'])) {
            return null;
        }

        return (float) $result['value'];
    }

    /**
     * WALK an OID and return numeric leaf values, or null when nothing usable.
     */
    protected function numericWalkValues(string $oid): ?array
    {
        $result = $this->snmp->walk($oid);

        if (! $result['ok']) {
            return null;
        }

        $values = [];
        foreach ($result['values'] as $value) {
            if (is_numeric($value)) {
                $values[] = (float) $value;
            }
        }

        return $values === [] ? null : $values;
    }
}
