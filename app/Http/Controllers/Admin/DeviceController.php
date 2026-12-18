<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDeviceRequest;
use App\Http\Requests\UpdateDeviceRequest;
use App\Models\Device;
use App\Models\DeviceProfile;
use App\Services\Snmp\SnmpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeviceController extends Controller
{
    public function index(Request $request): View
    {
        $query = Device::query()->with('profile');

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($type = $request->query('type')) {
            $query->where('device_type', $type);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $devices = $query->orderBy('name')->paginate(15)->withQueryString();

        return view('devices.index', [
            'devices' => $devices,
            'filters' => [
                'q' => $search,
                'type' => $type,
                'status' => $status,
            ],
        ]);
    }

    public function create(): View
    {
        return view('devices.create', [
            'profiles' => DeviceProfile::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreDeviceRequest $request): RedirectResponse
    {
        $data = $this->preparePayload($request);

        Device::create($data);

        return redirect()
            ->route('admin.devices.index')
            ->with('success', "Device '{$data['name']}' registered successfully.");
    }

    public function show(Device $device): View
    {
        $device->load(['profile', 'latestRecord', 'networkInterfaces.latestMetric']);

        $history = $device->monitoringRecords()
            ->orderByDesc('polled_at')
            ->limit(50)
            ->get();

        $alerts = $device->alerts()
            ->latest('last_triggered_at')
            ->limit(20)
            ->get();

        return view('devices.show', [
            'device' => $device,
            'history' => $history,
            'alerts' => $alerts,
        ]);
    }

    public function edit(Device $device): View
    {
        return view('devices.edit', [
            'device' => $device,
            'profiles' => DeviceProfile::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(UpdateDeviceRequest $request, Device $device): RedirectResponse
    {
        $data = $this->preparePayload($request, $device);

        $device->update($data);

        return redirect()
            ->route('admin.devices.index')
            ->with('success', "Device '{$data['name']}' updated successfully.");
    }

    public function destroy(Device $device): RedirectResponse
    {
        $name = $device->name;

        $device->delete();

        return redirect()
            ->route('admin.devices.index')
            ->with('success', "Device '{$name}' deleted.");
    }

    public function toggleMonitoring(Device $device): RedirectResponse
    {
        $device->update(['is_monitoring_enabled' => ! $device->is_monitoring_enabled]);

        $state = $device->is_monitoring_enabled ? 'enabled' : 'disabled';

        return redirect()
            ->back()
            ->with('success', "Monitoring {$state} for '{$device->name}'.");
    }

    /**
     * Live SNMP reachability + credential test.
     */
    public function testConnection(Device $device): JsonResponse
    {
        $result = SnmpService::createForDevice($device)->testConnection();

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'message' => $result['error'],
            ]);
        }

        $system = $result['system'];

        return response()->json([
            'ok' => true,
            'message' => sprintf(
                'Connected to %s via SNMPv%d.%s%s%s',
                $device->ip_address,
                $device->snmp_version,
                $system['name'] ? ' System name: '.$system['name'].'.' : '',
                $system['description'] ? ' Description: '.$system['description'].'.' : '',
                $system['uptime_ticks'] ? ' Uptime: '.floor($system['uptime_ticks'] / 8640000).'d '.floor(($system['uptime_ticks'] % 8640000) / 60000).'h.' : ''
            ),
        ]);
    }

    /**
     * Map validated input to model payload, handling optional credential updates.
     */
    private function preparePayload($request, ?Device $device = null): array
    {
        $data = $request->validated();

        $data['is_monitoring_enabled'] = $request->boolean('is_monitoring_enabled');
        $data['is_simulated'] = $request->boolean('is_simulated');

        // Blank credential fields keep the stored encrypted values on update.
        if ($device) {
            foreach (['snmp_community', 'snmp_v3_auth_password', 'snmp_v3_priv_password'] as $field) {
                if (empty($data[$field])) {
                    unset($data[$field]);
                }
            }
        } else {
            foreach (['snmp_community', 'snmp_v3_auth_password', 'snmp_v3_priv_password'] as $field) {
                $data[$field] = $data[$field] ?? null;
            }
        }

        return $data;
    }
}
