<?php

namespace App\Services\Monitoring;

use App\Models\Device;
use App\Models\InterfaceMetric;
use App\Models\NetworkInterface;
use App\Services\Snmp\SnmpService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Collects MIB-II ifTable (+ ifXTable 64-bit counters) data for a device,
 * syncs NetworkInterface rows and stores per-poll InterfaceMetric samples
 * with traffic rates computed from counter deltas.
 *
 * Rate math handles both 32-bit counter rollovers (2^32 wrap) and counter
 * resets (value jumped back to a low number without wrapping).
 */
class InterfaceCollector
{
    /** ifTable columns: OID suffix => key */
    protected const IF_COLUMNS = [
        '1' => 'if_index',
        '2' => 'description',
        '3' => 'type',
        '5' => 'speed',
        '6' => 'phys_address',
        '7' => 'admin_status',
        '8' => 'oper_status',
        '9' => 'last_change',
        '10' => 'in_octets',
        '13' => 'in_discards',
        '14' => 'in_errors',
        '16' => 'out_octets',
        '19' => 'out_discards',
        '20' => 'out_errors',
    ];

    /** ifXTable columns (64-bit / high-capacity extensions) */
    protected const IFX_COLUMNS = [
        '1' => 'if_name',
        '6' => 'hc_in_octets',
        '10' => 'hc_out_octets',
        '15' => 'high_speed',
    ];

    public const IF_TABLE_ENTRY = '1.3.6.1.2.1.2.2.1.';
    public const IFX_TABLE_ENTRY = '1.3.6.1.2.1.31.1.1.1.';

    public function __construct(protected SnmpService $snmp, protected AlertService $alerts)
    {
    }

    public static function forDevice(Device $device): self
    {
        return new self(SnmpService::createForDevice($device), new AlertService());
    }

    /**
     * Poll interfaces, sync rows and store one metric sample per interface.
     * Returns ['ok' => true, 'interfaces' => N] or ['ok' => false, 'error' => ...].
     */
    public function collect(Device $device, Carbon $sampledAt): array
    {
        $rows = $this->fetchRows();

        if (! $rows['ok']) {
            return $rows;
        }

        $sysUptime = $this->readSysUptimeTicks();

        $count = 0;

        foreach ($rows['interfaces'] as $ifIndex => $data) {
            $previousOper = NetworkInterface::query()
                ->where('device_id', $device->id)
                ->where('if_index', $ifIndex)
                ->value('oper_status');

            $iface = NetworkInterface::updateOrCreate(
                ['device_id' => $device->id, 'if_index' => $ifIndex],
                [
                    'name' => $data['if_name'] ?? $data['description'] ?? "if{$ifIndex}",
                    'description' => $data['description'] ?? null,
                    'mac_address' => $this->formatMac($data['phys_address'] ?? null),
                    'speed_bps' => $this->resolveSpeed($data),
                    'admin_status' => is_numeric($data['admin_status'] ?? null) ? (int) $data['admin_status'] : null,
                    'oper_status' => is_numeric($data['oper_status'] ?? null) ? (int) $data['oper_status'] : null,
                    'last_change_at' => $this->resolveLastChange($data, $sysUptime, $sampledAt),
                ]
            );

            $this->storeMetric($iface, $data, $sampledAt);

            $this->alerts->evaluateInterface($device, $iface, $previousOper === null ? null : (int) $previousOper);

            $count++;
        }

        return ['ok' => true, 'interfaces' => $count];
    }

    /**
     * WALK all ifTable + ifXTable columns and group values per ifIndex.
     */
    protected function fetchRows(): array
    {
        $interfaces = [];

        foreach ([static::IF_TABLE_ENTRY => static::IF_COLUMNS, static::IFX_TABLE_ENTRY => static::IFX_COLUMNS] as $prefix => $columns) {
            $walk = $this->snmp->walk(rtrim($prefix, '.'));

            // ifXTable is optional; only treat the mandatory ifTable as fatal.
            if (! $walk['ok']) {
                if ($prefix === static::IF_TABLE_ENTRY) {
                    return ['ok' => false, 'error' => $walk['error']];
                }

                continue;
            }

            foreach ($walk['values'] as $oid => $value) {
                if (! str_starts_with($oid, $prefix)) {
                    continue;
                }

                $rest = substr($oid, strlen($prefix));
                $dot = strpos($rest, '.');

                if ($dot === false) {
                    continue;
                }

                $column = substr($rest, 0, $dot);
                $ifIndex = (int) substr($rest, $dot + 1);
                $key = $columns[$column] ?? null;

                if ($key === null) {
                    continue;
                }

                $interfaces[$ifIndex][$key] = $value;
            }
        }

        if ($interfaces === []) {
            return ['ok' => false, 'error' => 'Device reported no interfaces via SNMP ifTable.'];
        }

        return ['ok' => true, 'interfaces' => $interfaces];
    }

    protected function readSysUptimeTicks(): ?int
    {
        $result = $this->snmp->get(SnmpService::OID_SYS_UPTIME);

        return ($result['ok'] && is_numeric($result['value'])) ? (int) $result['value'] : null;
    }

    protected function storeMetric(NetworkInterface $iface, array $data, Carbon $sampledAt): void
    {
        // Prefer 64-bit HC counters; fall back to 32-bit ifInOctets/ifOutOctets.
        $inOctets = $this->counterValue($data['hc_in_octets'] ?? $data['in_octets'] ?? null);
        $outOctets = $this->counterValue($data['hc_out_octets'] ?? $data['out_octets'] ?? null);

        $prev = InterfaceMetric::where('network_interface_id', $iface->id)
            ->orderByDesc('sampled_at')
            ->first();

        [$inRate, $outRate] = $this->computeRates($prev, $inOctets, $outOctets, $sampledAt, $iface);

        InterfaceMetric::create([
            'network_interface_id' => $iface->id,
            'in_octets' => $inOctets,
            'out_octets' => $outOctets,
            'in_rate_bps' => $inRate,
            'out_rate_bps' => $outRate,
            'in_errors' => $this->counterValue($data['in_errors'] ?? null),
            'out_errors' => $this->counterValue($data['out_errors'] ?? null),
            'in_discards' => $this->counterValue($data['in_discards'] ?? null),
            'out_discards' => $this->counterValue($data['out_discards'] ?? null),
            'sampled_at' => $sampledAt,
        ]);
    }

    /**
     * Rates from counter deltas: (cur - prev) * 8 / elapsed seconds.
     * Handles 32-bit wrap (2^32), 64-bit wrap (2^64) and counter resets.
     *
     * @return array{0: ?int, 1: ?int} [in_rate_bps, out_rate_bps]
     */
    protected function computeRates(?InterfaceMetric $prev, ?int $inOctets, ?int $outOctets, Carbon $now, NetworkInterface $iface): array
    {
        if (! $prev || $inOctets === null || $outOctets === null) {
            return [null, null];
        }

        $elapsed = $prev->sampled_at->diffInSeconds($now);

        if ($elapsed < 1) {
            return [null, null];
        }

        $inDiff = $this->counterDelta($prev->in_octets, $inOctets);
        $outDiff = $this->counterDelta($prev->out_octets, $outOctets);

        $inRate = $inDiff === null ? null : (int) round($inDiff * 8 / $elapsed);
        $outRate = $outDiff === null ? null : (int) round($outDiff * 8 / $elapsed);

        // Sanity guard: a rate can't exceed ~4x link speed; if it does the
        // counter almost certainly reset, report 0 for this sample instead
        // of a nonsense spike.
        $speed = $iface->speed_bps;

        if ($speed && $inRate !== null && $inRate > $speed * 4) {
            $inRate = 0;
        }

        if ($speed && $outRate !== null && $outRate > $speed * 4) {
            $outRate = 0;
        }

        return [$inRate, $outRate];
    }

    /**
     * Delta between two counter readings, resolving wrap/reset.
     */
    protected function counterDelta(?int $prev, ?int $cur): ?int
    {
        if ($prev === null || $cur === null) {
            return null;
        }

        if ($cur >= $prev) {
            return $cur - $prev;
        }

        // cur < prev: either a wrap or a reset. Pick whichever produces the
        // smaller (more plausible) delta.
        $rollover32 = (2 ** 32) - $prev + $cur;
        $rollover64 = (2 ** 64) - $prev + $cur;
        $reset = $cur;

        return min($rollover32, $rollover64, $reset);
    }

    protected function counterValue($raw): ?int
    {
        return is_numeric($raw) ? (int) $raw : null;
    }

    protected function resolveSpeed(array $data): ?int
    {
        // ifHighSpeed (Mbps) is authoritative for >1Gbps links.
        if (isset($data['high_speed']) && is_numeric($data['high_speed'])) {
            return (int) $data['high_speed'] * 1_000_000;
        }

        if (isset($data['speed']) && is_numeric($data['speed'])) {
            $speed = (int) $data['speed'];

            // 4294967295 means "speed exceeds 32-bit reporting".
            return $speed === 4294967295 ? null : $speed;
        }

        return null;
    }

    /**
     * ifLastChange is a timeticks offset relative to sysUpTime; convert to
     * an absolute timestamp: sampledAt - (sysUptime - ifLastChange)/100 s.
     */
    protected function resolveLastChange(array $data, ?int $sysUptimeTicks, Carbon $sampledAt): ?Carbon
    {
        if (! is_numeric($data['last_change'] ?? null) || $sysUptimeTicks === null) {
            return null;
        }

        $secondsAgo = max(0, ($sysUptimeTicks - (int) $data['last_change']) / 100);

        return $sampledAt->copy()->subSeconds((int) $secondsAgo);
    }

    protected function formatMac(?string $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $hex = preg_replace('/[^0-9a-fA-F]/', '', $raw);

        if (strlen($hex) < 12) {
            return $raw;
        }

        return implode(':', str_split(substr($hex, 0, 12), 2));
    }
}
