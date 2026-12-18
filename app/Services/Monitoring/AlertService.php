<?php

namespace App\Services\Monitoring;

use App\Models\Alert;
use App\Models\Device;
use App\Models\NetworkInterface;
use Illuminate\Support\Carbon;

/**
 * Creates/resolves alerts for one polling result, with deduplication:
 * an ongoing issue bumps occurrence_count on the existing alert instead
 * of creating a duplicate every poll cycle.
 */
class AlertService
{
    /**
     * @param array $result MetricCollector::collect() output
     */
    public function evaluate(Device $device, array $result): void
    {
        $this->evaluateAvailability($device, (bool) ($result['ok'] ?? false), $result['error'] ?? null);

        if (! ($result['ok'] ?? false)) {
            return;
        }

        $this->evaluateThreshold(
            $device,
            'cpu_high',
            'CPU',
            $device->cpu_threshold,
            $result['cpu_usage'] ?? null,
            fn (float $v) => sprintf('%s CPU usage %.1f%% exceeded the %d%% threshold.', $device->name, $v, $device->cpu_threshold)
        );

        $this->evaluateThreshold(
            $device,
            'memory_high',
            'Memory',
            $device->memory_threshold,
            $result['memory_usage'] ?? null,
            fn (float $v) => sprintf('%s memory usage %.1f%% exceeded the %d%% threshold.', $device->name, $v, $device->memory_threshold)
        );
    }

    protected function evaluateAvailability(Device $device, bool $online, ?string $error): void
    {
        $down = $this->ongoing($device->id, 'device_down');

        if (! $online) {
            $message = sprintf('%s (%s) is not responding: %s', $device->name, $device->ip_address, $error ?? 'unknown error');

            if ($down) {
                $down->increment('occurrence_count');
                $down->forceFill(['message' => $message, 'last_triggered_at' => now()])->save();

                return;
            }

            Alert::create([
                'device_id' => $device->id,
                'type' => 'device_down',
                'severity' => 'critical',
                'state' => 'active',
                'message' => $message,
                'first_triggered_at' => now(),
                'last_triggered_at' => now(),
            ]);

            return;
        }

        // Recovery: close any ongoing outage and record an informational device_up alert.
        if ($down) {
            $down->forceFill([
                'state' => 'resolved',
                'resolved_at' => now(),
                'message' => sprintf('%s (%s) recovered after outage.', $device->name, $device->ip_address),
            ])->save();

            Alert::create([
                'device_id' => $device->id,
                'type' => 'device_up',
                'severity' => 'info',
                'state' => 'active',
                'message' => sprintf('%s (%s) is back online.', $device->name, $device->ip_address),
                'first_triggered_at' => now(),
                'last_triggered_at' => now(),
            ]);
        }
    }

    protected function evaluateThreshold(Device $device, string $type, string $label, ?int $threshold, ?float $value, \Closure $message): void
    {
        if ($threshold === null || $value === null) {
            return;
        }

        $existing = $this->ongoing($device->id, $type);

        if ($value >= $threshold) {
            if ($existing) {
                $existing->increment('occurrence_count');
                $existing->forceFill(['message' => $message($value), 'last_triggered_at' => now()])->save();

                return;
            }

            Alert::create([
                'device_id' => $device->id,
                'type' => $type,
                'severity' => 'warning',
                'state' => 'active',
                'message' => $message($value),
                'first_triggered_at' => now(),
                'last_triggered_at' => now(),
            ]);

            return;
        }

        // Back under threshold: resolve the ongoing alert.
        if ($existing) {
            $existing->forceFill([
                'state' => 'resolved',
                'resolved_at' => now(),
                'message' => sprintf('%s usage back to normal (%.1f%%).', $label, $value),
            ])->save();
        }
    }

    /**
     * Interface up/down transitions. $previousOper is the stored oper_status
     * before this poll (null on first discovery).
     */
    public function evaluateInterface(Device $device, NetworkInterface $iface, ?int $previousOper): void
    {
        $current = $iface->oper_status;

        if ($current === null) {
            return;
        }

        $label = sprintf('%s (%s) on %s', $iface->name ?? "if{$iface->if_index}", $iface->if_index, $device->name);

        if ($current !== 1) {
            $this->upsertScoped(
                $device->id,
                'interface_down',
                $iface->id,
                sprintf('%s interface is DOWN (admin: %s).', $label, $iface->admin_status === 1 ? 'Up' : 'Down'),
                'critical'
            );

            return;
        }

        // Interface is up: close any ongoing interface_down for it.
        $down = $this->ongoingScoped($device->id, 'interface_down', $iface->id);

        if ($down) {
            $down->forceFill([
                'state' => 'resolved',
                'resolved_at' => now(),
                'message' => sprintf('%s interface is back UP.', $label),
            ])->save();
        }

        // Only announce recovery as a fresh informational alert on a real 0->1 transition.
        if ($previousOper !== null && $previousOper !== 1) {
            Alert::create([
                'device_id' => $device->id,
                'network_interface_id' => $iface->id,
                'type' => 'interface_up',
                'severity' => 'info',
                'state' => 'active',
                'message' => sprintf('%s interface is back UP.', $label),
                'first_triggered_at' => now(),
                'last_triggered_at' => now(),
            ]);
        }
    }

    protected function upsertScoped(int $deviceId, string $type, ?int $interfaceId, string $message, string $severity): void
    {
        $existing = $this->ongoingScoped($deviceId, $type, $interfaceId);

        if ($existing) {
            $existing->increment('occurrence_count');
            $existing->forceFill(['message' => $message, 'last_triggered_at' => now()])->save();

            return;
        }

        Alert::create([
            'device_id' => $deviceId,
            'network_interface_id' => $interfaceId,
            'type' => $type,
            'severity' => $severity,
            'state' => 'active',
            'message' => $message,
            'first_triggered_at' => now(),
            'last_triggered_at' => now(),
        ]);
    }

    protected function ongoingScoped(int $deviceId, string $type, ?int $interfaceId): ?Alert
    {
        return Alert::query()
            ->where('device_id', $deviceId)
            ->where('type', $type)
            ->whereIn('state', ['active', 'acknowledged'])
            ->when($interfaceId !== null, fn ($q) => $q->where('network_interface_id', $interfaceId))
            ->orderByDesc('first_triggered_at')
            ->first();
    }

    /**
     * The current non-resolved alert of a type for a device, if any.
     */
    protected function ongoing(int $deviceId, string $type): ?Alert
    {
        return Alert::query()
            ->where('device_id', $deviceId)
            ->where('type', $type)
            ->whereIn('state', ['active', 'acknowledged'])
            ->orderByDesc('first_triggered_at')
            ->first();
    }
}
