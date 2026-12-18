<?php

namespace App\Jobs;

use App\Models\Device;
use App\Models\MonitoringRecord;
use App\Services\Monitoring\AlertService;
use App\Services\Monitoring\InterfaceCollector;
use App\Services\Monitoring\MetricCollector;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Polls a single device, stores a monitoring record, refreshes the
 * device live-state and raises/resolves alerts.
 *
 * The dispatch-side lock ("monitor:device:{id}") prevents duplicate jobs
 * for the same device; this job releases it when it finishes.
 */
class MonitorDeviceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * SNMP failures are reported as normal results (not exceptions), so
     * retries only kick in for unexpected errors (DB, transient issues).
     */
    public int $tries = 3;

    /** SNMP poll worst case ~20s; generous ceiling for slow hosts. */
    public int $timeout = 120;

    public array $backoff = [30, 60];

    public function __construct(public int $deviceId)
    {
    }

    public function handle(AlertService $alerts): void
    {
        $device = Device::find($this->deviceId);

        if (! $device || ! $device->is_monitoring_enabled) {
            return;
        }

        // Duplicate-poll guard: if another worker already recorded a fresh
        // poll (e.g. lock expired while this job sat in the queue), skip.
        $freshWindow = max(10, intdiv($device->monitoring_interval_seconds, 2));
        if ($device->last_polled_at && $device->last_polled_at->gt(now()->subSeconds($freshWindow))) {
            return;
        }

        try {
            $result = MetricCollector::forDevice($device)->collect($device->profile);

            $polledAt = now();
            $status = $result['ok'] ? 'online' : 'unreachable';

            MonitoringRecord::create([
                'device_id' => $device->id,
                'status' => $status,
                'cpu_usage' => $result['cpu_usage'] ?? null,
                'memory_usage' => $result['memory_usage'] ?? null,
                'memory_total_mb' => $result['memory_total_mb'] ?? null,
                'memory_used_mb' => $result['memory_used_mb'] ?? null,
                'response_time_ms' => $result['response_time_ms'] ?? null,
                'error_message' => $result['ok'] ? null : ($result['error'] ?? null),
                'polled_at' => $polledAt,
            ]);

            $device->forceFill([
                'status' => $status,
                'last_polled_at' => $polledAt,
                'system_name' => $result['system']['name'] ?? $device->system_name,
                'system_description' => $result['system']['description'] ?? $device->system_description,
                'sys_uptime_ticks' => $result['system']['uptime_ticks'] ?? $device->sys_uptime_ticks,
            ])->save();

            $alerts->evaluate($device, $result);

            // Interface collection only makes sense for reachable devices.
            if ($result['ok']) {
                $interfaces = InterfaceCollector::forDevice($device)->collect($device, $polledAt);

                if (! $interfaces['ok']) {
                    Log::warning('Interface collection failed', [
                        'device_id' => $device->id,
                        'error' => $interfaces['error'],
                    ]);
                }
            }
        } finally {
            $this->releaseDispatchLock();
        }
    }

    public function failed(\Throwable $exception): void
    {
        $this->releaseDispatchLock();

        Log::error('MonitorDeviceJob failed', [
            'device_id' => $this->deviceId,
            'error' => $exception->getMessage(),
        ]);
    }

    protected function releaseDispatchLock(): void
    {
        try {
            Cache::lock("monitor:device:{$this->deviceId}", 10)->forceRelease();
        } catch (\Throwable $e) {
            // Lock may already be expired; never fail the job because of it.
        }
    }
}
