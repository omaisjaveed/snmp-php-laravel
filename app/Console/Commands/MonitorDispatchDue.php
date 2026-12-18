<?php

namespace App\Console\Commands;

use App\Jobs\MonitorDeviceJob;
use App\Models\Device;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Step 1 + 2 of the monitoring pipeline: retrieve all enabled devices and
 * dispatch a queue job for each one that is due for polling.
 *
 * Duplicate prevention: a per-device cache lock is acquired before
 * dispatching; MonitorDeviceJob releases it when it finishes.
 */
class MonitorDispatchDue extends Command
{
    protected $signature = 'monitor:dispatch-due';

    protected $description = 'Dispatch monitoring jobs for enabled devices that are due for polling';

    /** How long the per-device dispatch lock lives if a worker never releases it. */
    protected int $lockTtl = 120;

    public function handle(): int
    {
        $now = Carbon::now();

        $due = Device::query()
            ->enabled()
            ->get()
            ->filter(function (Device $device) use ($now) {
                if ($device->last_polled_at === null) {
                    return true;
                }

                return $device->last_polled_at->getTimestamp() + $device->monitoring_interval_seconds <= $now->getTimestamp();
            });

        if ($due->isEmpty()) {
            return self::SUCCESS;
        }

        $dispatched = 0;

        foreach ($due as $device) {
            // Skip if a job for this device is already queued/running.
            $lock = Cache::lock("monitor:device:{$device->id}", $this->lockTtl);
            if (! $lock->get()) {
                continue;
            }

            MonitorDeviceJob::dispatch($device->id);
            $dispatched++;
        }

        if ($dispatched > 0) {
            $this->info("[{$now->toDateTimeString()}] Dispatched {$dispatched}/{$due->count()} due device(s).");
        }

        return self::SUCCESS;
    }
}
