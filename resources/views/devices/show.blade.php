@extends('layouts.admin')

@php
    $latest = $device->latestRecord;
    $uptimeTicks = $device->sys_uptime_ticks;
    $uptime = $uptimeTicks ? sprintf(
        '%dd %dh %dm',
        floor($uptimeTicks / 8640000),
        floor(($uptimeTicks % 8640000) / 60000),
        floor(($uptimeTicks % 60000) / 1000)
    ) : null;

    $chartData = [
        'labels' => $history->sortBy('polled_at')->map(fn ($r) => $r->polled_at->format('H:i:s'))->values(),
        'cpu' => $history->sortBy('polled_at')->map(fn ($r) => $r->cpu_usage)->values(),
        'memory' => $history->sortBy('polled_at')->map(fn ($r) => $r->memory_usage)->values(),
    ];
@endphp

@section('title', 'Device: '.$device->name)
@section('page_title', 'Device Details')

@section('content')
<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
    <div>
        <h5 class="mb-1">
            {{ $device->name }}
            <span class="badge badge-status-{{ $device->status }} ms-1">{{ ucfirst($device->status) }}</span>
            @if ($device->is_simulated)<span class="badge bg-info text-dark">Simulated</span>@endif
            @if (! $device->is_monitoring_enabled)<span class="badge bg-secondary">Monitoring Off</span>@endif
        </h5>
        <div class="text-muted small">
            <code>{{ $device->ip_address }}</code> &middot; {{ ucfirst($device->device_type) }}
            @if ($device->location) &middot; <i class="bi bi-geo-alt"></i> {{ $device->location }} @endif
            &middot; Last polled: {{ $device->last_polled_at?->diffForHumans() ?? 'never' }}
        </div>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" id="btn-test-connection" data-device="{{ $device->id }}">
            <i class="bi bi-lightning me-1"></i> Test Connection
        </button>
        <a href="{{ route('admin.devices.edit', $device) }}" class="btn btn-primary btn-sm">
            <i class="bi bi-pencil me-1"></i> Edit
        </a>
    </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-overview" type="button">Overview</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-interfaces" type="button">Interfaces <span class="badge bg-secondary ms-1">{{ $device->networkInterfaces->count() }}</span></button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-history" type="button">Monitoring History</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-alerts" type="button">Alerts <span class="badge bg-danger ms-1">{{ $device->activeAlerts->count() }}</span></button></li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="tab-overview">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-semibold">System Information</div>
                    <div class="card-body small">
                        <dl class="row mb-0">
                            <dt class="col-5 text-muted">System Name</dt><dd class="col-7">{{ $device->system_name ?? '-' }}</dd>
                            <dt class="col-5 text-muted">Description</dt><dd class="col-7 text-break">{{ $device->system_description ?? '-' }}</dd>
                            <dt class="col-5 text-muted">Uptime</dt><dd class="col-7">{{ $uptime ?? '-' }}</dd>
                            <dt class="col-5 text-muted">SNMP</dt><dd class="col-7">v{{ $device->snmp_version }} @ {{ $device->snmp_port }}</dd>
                            <dt class="col-5 text-muted">Profile</dt><dd class="col-7">{{ $device->profile?->name ?? 'Generic' }}</dd>
                        </dl>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-semibold">Current Metrics</div>
                    <div class="card-body">
                        @if ($latest && $latest->status === 'online')
                            <div class="mb-3">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span><i class="bi bi-cpu me-1 text-primary"></i>CPU</span>
                                    <span class="fw-semibold">{{ number_format($latest->cpu_usage ?? 0, 1) }}%</span>
                                </div>
                                <div class="progress" style="height: 10px;">
                                    <div class="progress-bar {{ ($latest->cpu_usage ?? 0) >= $device->cpu_threshold ? 'bg-danger' : ((($latest->cpu_usage ?? 0) >= $device->cpu_threshold * 0.8) ? 'bg-warning' : 'bg-success') }}"
                                        style="width: {{ min(100, $latest->cpu_usage ?? 0) }}%"></div>
                                </div>
                                <div class="text-muted small mt-1">Threshold: {{ $device->cpu_threshold }}%</div>
                            </div>
                            @if ($latest->memory_usage !== null)
                                <div class="mb-2">
                                    <div class="d-flex justify-content-between small mb-1">
                                        <span><i class="bi bi-memory me-1 text-success"></i>Memory</span>
                                        <span class="fw-semibold">{{ number_format($latest->memory_usage, 1) }}%</span>
                                    </div>
                                    <div class="progress" style="height: 10px;">
                                        <div class="progress-bar {{ $latest->memory_usage >= $device->memory_threshold ? 'bg-danger' : (($latest->memory_usage >= $device->memory_threshold * 0.8) ? 'bg-warning' : 'bg-success') }}"
                                            style="width: {{ min(100, $latest->memory_usage) }}%"></div>
                                    </div>
                                    <div class="text-muted small mt-1">
                                        Threshold: {{ $device->memory_threshold }}%
                                        @if ($latest->memory_used_mb !== null && $latest->memory_total_mb)
                                            &middot; {{ number_format($latest->memory_used_mb, 0) }} / {{ number_format($latest->memory_total_mb, 0) }} MB
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div class="text-muted small"><i class="bi bi-memory me-1"></i>Memory OIDs not supported by this device profile.</div>
                            @endif
                            <hr>
                            <div class="small text-muted">Response time: {{ $latest->response_time_ms ?? '-' }} ms &middot; Polled {{ $latest->polled_at->diffForHumans() }}</div>
                        @elseif ($latest)
                            <div class="text-center py-3">
                                <i class="bi bi-plug fs-1 text-danger d-block mb-2 opacity-50"></i>
                                <div class="fw-semibold">Device unreachable</div>
                                <div class="text-muted small mt-1">{{ \Illuminate\Support\Str::limit($latest->error_message, 120) }}</div>
                            </div>
                        @else
                            <div class="text-muted small">Waiting for the first monitoring poll...</div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-header bg-white fw-semibold">Settings</div>
                    <div class="card-body small">
                        <dl class="row mb-0">
                            <dt class="col-6 text-muted">Monitoring</dt><dd class="col-6">{{ $device->is_monitoring_enabled ? 'Enabled' : 'Disabled' }}</dd>
                            <dt class="col-6 text-muted">Interval</dt><dd class="col-6">{{ $device->monitoring_interval_seconds }}s</dd>
                            <dt class="col-6 text-muted">Registered</dt><dd class="col-6">{{ $device->created_at->format('d M Y H:i') }}</dd>
                            @if ($device->description)
                                <dt class="col-12 text-muted mt-2">Notes</dt>
                                <dd class="col-12">{{ $device->description }}</dd>
                            @endif
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-interfaces">
        <div class="card shadow-sm">
            <div class="card-body p-0">
                @if ($device->networkInterfaces->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-ethernet fs-1 d-block mb-2 opacity-50"></i>
                        Interface data will appear after the next successful SNMP poll.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0 align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th><th>Name</th><th>Description</th><th>Status</th><th>Speed</th>
                                    <th>In / Out Rate</th><th>Total In / Out</th><th>Errors (in/out)</th><th>MAC</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($device->networkInterfaces->sortBy('if_index') as $iface)
                                    @php
                                        $m = $iface->latestMetric;
                                        $fmtRate = function ($bps) {
                                            if ($bps === null) return '-';
                                            $abs = abs($bps);
                                            if ($abs >= 1e9) return number_format($bps / 1e9, 2) . ' Gbps';
                                            if ($abs >= 1e6) return number_format($bps / 1e6, 2) . ' Mbps';
                                            if ($abs >= 1e3) return number_format($bps / 1e3, 1) . ' Kbps';
                                            return $bps . ' bps';
                                        };
                                        $fmtBytes = function ($octets) {
                                            if ($octets === null) return '-';
                                            $bytes = $octets;
                                            foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $u) {
                                                if (abs($bytes) < 1024) return number_format($bytes, $u === 'B' ? 0 : 1) . ' ' . $u;
                                                $bytes /= 1024;
                                            }
                                            return number_format($bytes, 1) . ' PB';
                                        };
                                    @endphp
                                    <tr>
                                        <td class="text-muted">{{ $iface->if_index }}</td>
                                        <td class="fw-semibold">{{ $iface->name ?? '-' }}</td>
                                        <td class="small text-muted">{{ \Illuminate\Support\Str::limit($iface->description, 40) ?? '-' }}</td>
                                        <td>
                                            <span class="badge {{ $iface->oper_status === 1 ? 'bg-success' : 'bg-danger' }}" title="Admin: {{ $iface->admin_status === 1 ? 'Up' : 'Down' }}">
                                                {{ $iface->oper_status === 1 ? 'Up' : 'Down' }}
                                            </span>
                                        </td>
                                        <td class="small">{{ $iface->speed_bps ? number_format($iface->speed_bps / 1e6, 0) . ' Mbps' : '-' }}</td>
                                        <td class="small">
                                            <span class="text-success">&#9650; {{ $fmtRate($m?->in_rate_bps) }}</span><br>
                                            <span class="text-danger">&#9660; {{ $fmtRate($m?->out_rate_bps) }}</span>
                                        </td>
                                        <td class="small text-muted">
                                            {{ $fmtBytes($m?->in_octets) }}<br>{{ $fmtBytes($m?->out_octets) }}
                                        </td>
                                        <td class="small">
                                            {{ ($m?->in_errors ?? 0) + ($m?->in_discards ?? 0) }} /
                                            {{ ($m?->out_errors ?? 0) + ($m?->out_discards ?? 0) }}
                                        </td>
                                        <td class="small text-muted font-monospace">{{ $iface->mac_address ?? '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-history">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">CPU / Memory Trend (last {{ $history->count() }} polls)</div>
            <div class="card-body">
                @if ($history->where('status', 'online')->count() < 2)
                    <div class="text-center text-muted py-4">Not enough data yet — chart appears after a few polls.</div>
                @else
                    <div style="height: 300px;"><canvas id="history-chart"></canvas></div>
                @endif
            </div>
        </div>
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Recent Monitoring Records</div>
            <div class="card-body p-0">
                @if ($history->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-clock-history fs-1 d-block mb-2 opacity-50"></i>
                        Monitoring history will appear here once automatic monitoring runs.
                    </div>
                @else
                    <div class="table-responsive" style="max-height: 400px;">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr><th>Polled At</th><th>Status</th><th>CPU %</th><th>Memory %</th><th>Response (ms)</th><th>Error</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($history as $record)
                                    <tr>
                                        <td class="small">{{ $record->polled_at->format('d M Y H:i:s') }}</td>
                                        <td><span class="badge badge-status-{{ $record->status }}">{{ ucfirst($record->status) }}</span></td>
                                        <td>{{ $record->cpu_usage !== null ? number_format($record->cpu_usage, 1) : '-' }}</td>
                                        <td>{{ $record->memory_usage !== null ? number_format($record->memory_usage, 1) : '-' }}</td>
                                        <td>{{ $record->response_time_ms ?? '-' }}</td>
                                        <td class="small text-danger">{{ \Illuminate\Support\Str::limit($record->error_message, 60) ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="tab-alerts">
        <div class="card shadow-sm">
            <div class="card-body p-0">
                @if ($alerts->isEmpty())
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-bell fs-1 d-block mb-2 opacity-50"></i>
                        No alerts for this device.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr><th>Type</th><th>Severity</th><th>State</th><th>Message</th><th>Last Triggered</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($alerts as $alert)
                                    <tr>
                                        <td class="small">{{ str_replace('_', ' ', $alert->type) }}</td>
                                        <td><span class="badge bg-{{ ['critical' => 'danger', 'warning' => 'warning text-dark', 'info' => 'info'][$alert->severity] }}">{{ ucfirst($alert->severity) }}</span></td>
                                        <td class="small">{{ ucfirst($alert->state) }} (x{{ $alert->occurrence_count }})</td>
                                        <td class="small">{{ $alert->message }}</td>
                                        <td class="small text-muted">{{ $alert->last_triggered_at?->diffForHumans() }}</td>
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

@push('scripts')
<script>
    document.getElementById('btn-test-connection')?.addEventListener('click', async function () {
        const btn = this;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Testing...';
        try {
            const res = await fetch('{{ route('admin.devices.test-connection', $device) }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json',
                },
            });
            const data = await res.json();
            alert(data.message);
        } catch (e) {
            alert('Request failed: ' + e.message);
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-lightning me-1"></i> Test Connection';
        }
    });

    // CPU / Memory history chart
    (function () {
        const canvas = document.getElementById('history-chart');
        if (!canvas || typeof Chart === 'undefined') return;

        const data = @json($chartData);

        new Chart(canvas, {
            type: 'line',
            data: {
                labels: data.labels,
                datasets: [
                    {
                        label: 'CPU %',
                        data: data.cpu,
                        borderColor: '#0d6efd',
                        backgroundColor: 'rgba(13, 110, 253, 0.1)',
                        fill: true,
                        tension: 0.3,
                        pointRadius: 2,
                        spanGaps: true,
                    },
                    {
                        label: 'Memory %',
                        data: data.memory,
                        borderColor: '#198754',
                        backgroundColor: 'rgba(25, 135, 84, 0.1)',
                        fill: true,
                        tension: 0.3,
                        pointRadius: 2,
                        spanGaps: true,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y: { min: 0, max: 100, ticks: { callback: (v) => v + '%' } },
                },
            },
        });
    })();
</script>
@endpush
