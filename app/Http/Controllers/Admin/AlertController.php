<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Device;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AlertController extends Controller
{
    public function index(Request $request): View
    {
        $query = Alert::query()
            ->with(['device', 'networkInterface'])
            ->orderByDesc('last_triggered_at');

        if ($state = $request->input('state')) {
            $query->where('state', $state);
        }

        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        if ($severity = $request->input('severity')) {
            $query->where('severity', $severity);
        }

        if ($deviceId = $request->input('device_id')) {
            $query->where('device_id', $deviceId);
        }

        return view('alerts.index', [
            'alerts' => $query->paginate(25)->withQueryString(),
            'devices' => Device::orderBy('name')->get(['id', 'name']),
            'filters' => [
                'state' => (string) $request->input('state', ''),
                'type' => (string) $request->input('type', ''),
                'severity' => (string) $request->input('severity', ''),
                'device_id' => (int) $request->input('device_id', 0),
            ],
            'stats' => [
                'active' => Alert::whereIn('state', ['active'])->count(),
                'acknowledged' => Alert::where('state', 'acknowledged')->count(),
                'resolved' => Alert::where('state', 'resolved')->count(),
                'critical' => Alert::whereIn('state', ['active', 'acknowledged'])->where('severity', 'critical')->count(),
            ],
        ]);
    }

    public function acknowledge(Alert $alert): RedirectResponse
    {
        $alert->forceFill(['state' => 'acknowledged', 'acknowledged_at' => now()])->save();

        return back()->with('status', 'Alert acknowledged.');
    }

    public function resolve(Alert $alert): RedirectResponse
    {
        $alert->forceFill(['state' => 'resolved', 'resolved_at' => now()])->save();

        return back()->with('status', 'Alert resolved.');
    }
}
