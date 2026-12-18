@extends('layouts.admin')

@section('title', 'Devices')
@section('page_title', 'Device Management')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0">Registered Devices</h5>
    <a href="{{ route('admin.devices.create') }}" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1"></i> Add Device
    </a>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white py-3">
        <form method="GET" action="{{ route('admin.devices.index') }}" class="row g-2">
            <div class="col-md-4">
                <input type="text" name="q" class="form-control" placeholder="Search name, IP or location..."
                       value="{{ $filters['q'] }}">
            </div>
            <div class="col-md-3">
                <select name="type" class="form-select">
                    <option value="">All Types</option>
                    @foreach (['router', 'switch', 'server', 'firewall', 'printer', 'other'] as $t)
                        <option value="{{ $t }}" @selected($filters['type'] === $t)>{{ ucfirst($t) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">All Statuses</option>
                    @foreach (['online', 'offline', 'unreachable', 'unknown'] as $s)
                        <option value="{{ $s }}" @selected($filters['status'] === $s)>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-outline-primary flex-fill"><i class="bi bi-search"></i></button>
                <a href="{{ route('admin.devices.index') }}" class="btn btn-outline-secondary" title="Clear"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>

    @if ($devices->isEmpty())
        <div class="card-body text-center text-muted py-5">
            <i class="bi bi-hdd-network fs-1 d-block mb-2 opacity-50"></i>
            @if ($filters['q'] || $filters['type'] || $filters['status'])
                No devices match your filters.
            @else
                No devices registered yet. Click <strong>Add Device</strong> to get started.
            @endif
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>IP Address</th>
                        <th>Type</th>
                        <th>Status</th>
                        <th>Version</th>
                        <th>Interval</th>
                        <th>Monitoring</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($devices as $device)
                        <tr>
                            <td>
                                <a href="{{ route('admin.devices.show', $device) }}" class="fw-semibold text-decoration-none">
                                    {{ $device->name }}
                                </a>
                                @if ($device->is_simulated)
                                    <span class="badge bg-info text-dark ms-1" title="Simulated device">SIM</span>
                                @endif
                                <div class="text-muted small">{{ $device->location }}</div>
                            </td>
                            <td><code>{{ $device->ip_address }}</code></td>
                            <td>{{ ucfirst($device->device_type) }}</td>
                            <td><span class="badge badge-status-{{ $device->status }}">{{ ucfirst($device->status) }}</span></td>
                            <td class="small">v{{ $device->snmp_version }}</td>
                            <td class="small">
                                @if ($device->monitoring_interval_seconds < 60)
                                    {{ $device->monitoring_interval_seconds }}s
                                @else
                                    {{ $device->monitoring_interval_seconds / 60 }}m
                                @endif
                            </td>
                            <td>
                                <form method="POST" action="{{ route('admin.devices.toggle-monitoring', $device) }}" class="form-check form-switch m-0">
                                    @csrf
                                    <input class="form-check-input" type="checkbox" role="switch"
                                           @checked($device->is_monitoring_enabled)
                                           onchange="this.form.submit()">
                                </form>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <a href="{{ route('admin.devices.show', $device) }}" class="btn btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a>
                                    <a href="{{ route('admin.devices.edit', $device) }}" class="btn btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="{{ route('admin.devices.destroy', $device) }}"
                                          onsubmit="return confirm('Delete device {{ $device->name }}? This removes its history and alerts too.');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white">
            {{ $devices->links() }}
        </div>
    @endif
</div>
@endsection
