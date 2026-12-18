@extends('layouts.admin')

@section('title', 'Dashboard')
@section('page_title', 'Network Monitoring Dashboard')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="mb-0">Overview</h5>
        <span class="text-muted small">Live data from database - updated by the monitoring service.</span>
    </div>
    <a href="{{ route('admin.devices.create') }}" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1"></i> Add Device
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="icon-box bg-primary bg-opacity-10 text-primary"><i class="bi bi-hdd-network"></i></div>
                <div>
                    <div class="fs-4 fw-bold">{{ $stats['total_devices'] }}</div>
                    <div class="text-muted small">Total Devices</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="icon-box bg-success bg-opacity-10 text-success"><i class="bi bi-wifi"></i></div>
                <div>
                    <div class="fs-4 fw-bold text-success">{{ $stats['online_devices'] }}</div>
                    <div class="text-muted small">Online</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="icon-box bg-danger bg-opacity-10 text-danger"><i class="bi bi-plug-off"></i></div>
                <div>
                    <div class="fs-4 fw-bold text-danger">{{ $stats['offline_devices'] }}</div>
                    <div class="text-muted small">Offline</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="icon-box bg-warning bg-opacity-10 text-warning"><i class="bi bi-exclamation-triangle"></i></div>
                <div>
                    <div class="fs-4 fw-bold text-warning">{{ $stats['unreachable_devices'] }}</div>
                    <div class="text-muted small">Unreachable</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="icon-box bg-info bg-opacity-10 text-info"><i class="bi bi-arrow-repeat"></i></div>
                <div>
                    <div class="fs-4 fw-bold">{{ $stats['enabled_devices'] }}</div>
                    <div class="text-muted small">Monitored</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="icon-box bg-secondary bg-opacity-10 text-secondary"><i class="bi bi-bell"></i></div>
                <div>
                    <div class="fs-4 fw-bold">{{ $recentAlerts->count() }}</div>
                    <div class="text-muted small">Recent Alerts</div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-clock-history me-1"></i> Device Status History</div>
            <div class="card-body p-0">
                @if ($statusHistory->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                        No status history yet. Monitoring starts in Phase 3.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr><th>Device</th><th>Status</th><th>Last Polled</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($statusHistory as $d)
                                    <tr>
                                        <td><a href="{{ route('admin.devices.show', $d) }}">{{ $d->name }}</a></td>
                                        <td><span class="badge badge-status-{{ $d->status }}">{{ ucfirst($d->status) }}</span></td>
                                        <td class="text-muted small">{{ $d->last_polled_at?->diffForHumans() ?? 'Never' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold"><i class="bi bi-bell me-1"></i> Recent Alerts</div>
            <div class="card-body p-0">
                @if ($recentAlerts->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                        No alerts yet.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr><th>Device</th><th>Type</th><th>Severity</th><th>When</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($recentAlerts as $alert)
                                    <tr>
                                        <td>{{ $alert->device?->name ?? '-' }}</td>
                                        <td class="small">{{ str_replace('_', ' ', $alert->type) }}</td>
                                        <td>
                                            <span class="badge bg-{{ ['critical' => 'danger', 'warning' => 'warning text-dark', 'info' => 'info'][$alert->severity] }}">
                                                {{ ucfirst($alert->severity) }}
                                            </span>
                                        </td>
                                        <td class="text-muted small">{{ $alert->last_triggered_at?->diffForHumans() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
