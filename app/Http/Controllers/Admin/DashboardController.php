<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Device;
use App\Models\MonitoringRecord;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'total_devices' => Device::count(),
            'online_devices' => Device::where('status', 'online')->count(),
            'offline_devices' => Device::where('status', 'offline')->count(),
            'unreachable_devices' => Device::where('status', 'unreachable')->count(),
            'enabled_devices' => Device::enabled()->count(),
        ];

        $recentAlerts = Alert::with('device')
            ->latest('last_triggered_at')
            ->limit(8)
            ->get();

        $recentRecords = MonitoringRecord::with('device')
            ->latest('polled_at')
            ->limit(10)
            ->get();

        $statusHistory = Device::whereIn('status', ['online', 'offline', 'unreachable'])
            ->orderBy('updated_at', 'desc')
            ->limit(10)
            ->get(['id', 'name', 'status', 'last_polled_at', 'updated_at']);

        return view('dashboard.index', [
            'stats' => $stats,
            'recentAlerts' => $recentAlerts,
            'recentRecords' => $recentRecords,
            'statusHistory' => $statusHistory,
        ]);
    }
}
