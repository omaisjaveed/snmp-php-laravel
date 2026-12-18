@extends('layouts.admin')

@section('title', 'Alerts')
@section('page_title', 'Alerts')

@section('content')
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="card shadow-sm border-start border-danger border-3">
            <div class="card-body">
                <div class="text-muted small">Active</div>
                <div class="fs-3 fw-semibold">{{ $stats['active'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-start border-warning border-3">
            <div class="card-body">
                <div class="text-muted small">Acknowledged</div>
                <div class="fs-3 fw-semibold">{{ $stats['acknowledged'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-start border-success border-3">
            <div class="card-body">
                <div class="text-muted small">Resolved</div>
                <div class="fs-3 fw-semibold">{{ $stats['resolved'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card shadow-sm border-start border-secondary border-3">
            <div class="card-body">
                <div class="text-muted small">Unhandled Critical</div>
                <div class="fs-3 fw-semibold">{{ $stats['critical'] }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white">
        <form class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">State</label>
                <select name="state" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach (['active' => 'Active', 'acknowledged' => 'Acknowledged', 'resolved' => 'Resolved'] as $v => $label)
                        <option value="{{ $v }}" @selected($filters['state'] === $v)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">Type</label>
                <select name="type" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach (['device_down' => 'Device Down', 'device_up' => 'Device Up', 'cpu_high' => 'CPU High', 'memory_high' => 'Memory High', 'interface_down' => 'Interface Down', 'interface_up' => 'Interface Up'] as $v => $label)
                        <option value="{{ $v }}" @selected($filters['type'] === $v)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Severity</label>
                <select name="severity" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach (['critical' => 'Critical', 'warning' => 'Warning', 'info' => 'Info'] as $v => $label)
                        <option value="{{ $v }}" @selected($filters['severity'] === $v)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Device</label>
                <select name="device_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach ($devices as $device)
                        <option value="{{ $device->id }}" @selected($filters['device_id'] === $device->id)>{{ $device->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-primary btn-sm flex-fill"><i class="bi bi-funnel me-1"></i> Filter</button>
                <a href="{{ route('admin.alerts.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
    <div class="card-body p-0">
        @if ($alerts->isEmpty())
            <div class="text-center text-muted py-5">
                <i class="bi bi-check2-circle fs-1 d-block mb-2 opacity-50"></i>
                @if (array_filter($filters))
                    No alerts match the selected filters.
                @else
                    No alerts recorded yet.
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Device</th><th>Type</th><th>Severity</th><th>Message</th>
                            <th>State</th><th>Occurrences</th><th>Last Triggered</th><th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($alerts as $alert)
                            <tr>
                                <td>
                                    <a href="{{ route('admin.devices.show', $alert->device) }}" class="fw-semibold text-decoration-none">
                                        {{ $alert->device?->name ?? '#' . $alert->device_id }}
                                    </a>
                                    @if ($alert->networkInterface)
                                        <div class="small text-muted">{{ $alert->networkInterface->name ?? 'if' . $alert->networkInterface->if_index }}</div>
                                    @endif
                                </td>
                                <td class="small">{{ str_replace('_', ' ', $alert->type) }}</td>
                                <td>
                                    <span class="badge bg-{{ ['critical' => 'danger', 'warning' => 'warning text-dark', 'info' => 'info'][$alert->severity] }}">
                                        {{ ucfirst($alert->severity) }}
                                    </span>
                                </td>
                                <td class="small" style="max-width: 360px;">{{ $alert->message }}</td>
                                <td>
                                    <span class="badge bg-{{ ['active' => 'danger', 'acknowledged' => 'warning text-dark', 'resolved' => 'success'][$alert->state] }}">
                                        {{ ucfirst($alert->state) }}
                                    </span>
                                </td>
                                <td class="small">x{{ $alert->occurrence_count }}</td>
                                <td class="small text-muted">{{ $alert->last_triggered_at?->format('d M Y H:i:s') }}</td>
                                <td class="text-end">
                                    @if ($alert->state !== 'resolved')
                                        <form action="{{ route('admin.alerts.acknowledge', $alert) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button class="btn btn-outline-warning btn-sm" @if($alert->state === 'acknowledged') disabled @endif title="Acknowledge">
                                                <i class="bi bi-check2"></i>
                                            </button>
                                        </form>
                                        <form action="{{ route('admin.alerts.resolve', $alert) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button class="btn btn-outline-success btn-sm" title="Resolve">
                                                <i class="bi bi-check2-circle"></i>
                                            </button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    @if ($alerts->hasPages())
        <div class="card-footer bg-white">{{ $alerts->links() }}</div>
    @endif
</div>
@endsection
