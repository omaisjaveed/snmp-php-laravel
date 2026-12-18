@extends('layouts.admin')

@section('title', $device->exists ? 'Edit Device' : 'Add Device')
@section('page_title', $device->exists ? 'Edit Device' : 'Add Device')

@php
    $isEdit = $device->exists;
    $oldOr = fn ($field, $default = '') => old($field, $device->exists ? $device->$field : $default);
@endphp

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-9 col-xl-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white">
                <strong><i class="bi bi-hdd-network me-1"></i> {{ $isEdit ? 'Edit: '.$device->name : 'Register a new network device' }}</strong>
            </div>
            <div class="card-body">
                <form method="POST"
                      action="{{ $isEdit ? route('admin.devices.update', $device) : route('admin.devices.store') }}"
                      id="device-form" novalidate>
                    @csrf
                    @if ($isEdit) @method('PUT') @endif

                    <h6 class="text-uppercase text-muted small mb-3">General</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Device Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                                   value="{{ $oldOr('name') }}" required placeholder="e.g. Core Switch 1">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">IP Address <span class="text-danger">*</span></label>
                            <input type="text" name="ip_address" class="form-control @error('ip_address') is-invalid @enderror"
                                   value="{{ $oldOr('ip_address') }}" required placeholder="e.g. 192.168.1.1">
                            @error('ip_address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Device Type <span class="text-danger">*</span></label>
                            <select name="device_type" class="form-select @error('device_type') is-invalid @enderror">
                                @foreach (['router', 'switch', 'server', 'firewall', 'printer', 'other'] as $t)
                                    <option value="{{ $t }}" @selected($oldOr('device_type', 'other') === $t)>{{ ucfirst($t) }}</option>
                                @endforeach
                            </select>
                            @error('device_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Location</label>
                            <input type="text" name="location" class="form-control"
                                   value="{{ $oldOr('location') }}" placeholder="e.g. Server Room, Floor 2">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Device Profile</label>
                            <select name="device_profile_id" class="form-select">
                                <option value="">Generic (standard MIBs)</option>
                                @foreach ($profiles as $profile)
                                    <option value="{{ $profile->id }}" @selected($oldOr('device_profile_id') == $profile->id)>
                                        {{ $profile->name }}
                                    </option>
                                @endforeach
                            </select>
                            <div class="form-text">Vendor-specific CPU/MEM OIDs (used in later phases).</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="2">{{ $oldOr('description') }}</textarea>
                        </div>
                    </div>

                    <h6 class="text-uppercase text-muted small mb-3">SNMP Connection</h6>
                    <div class="row g-3 mb-2">
                        <div class="col-md-3">
                            <label class="form-label">SNMP Version <span class="text-danger">*</span></label>
                            <select name="snmp_version" id="snmp_version" class="form-select @error('snmp_version') is-invalid @enderror">
                                <option value="1" @selected((string) $oldOr('snmp_version', '2') === '1')>v1</option>
                                <option value="2" @selected((string) $oldOr('snmp_version', '2') === '2')>v2c</option>
                                <option value="3" @selected((string) $oldOr('snmp_version', '2') === '3')>v3</option>
                            </select>
                            @error('snmp_version')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Port</label>
                            <input type="number" name="snmp_port" class="form-control @error('snmp_port') is-invalid @enderror"
                                   value="{{ $oldOr('snmp_port', 161) }}" min="1" max="65535">
                            @error('snmp_port')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6" id="community-field">
                            <label class="form-label">Community String <span class="js-req-mark text-danger">*</span></label>
                            <input type="password" name="snmp_community" class="form-control @error('snmp_community') is-invalid @enderror"
                                   value="{{ $oldOr('snmp_community') }}"
                                   placeholder="{{ $isEdit ? 'Leave blank to keep current' : 'e.g. public' }}"
                                   autocomplete="new-password">
                            @error('snmp_community')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">Stored encrypted. Never shown in logs or API responses.</div>
                        </div>
                    </div>

                    <div id="v3-fields" class="row g-3 mb-4 border rounded p-3 bg-light d-none">
                        <div class="col-md-4">
                            <label class="form-label">v3 Username <span class="js-req-mark text-danger">*</span></label>
                            <input type="text" name="snmp_v3_username" class="form-control @error('snmp_v3_username') is-invalid @enderror"
                                   value="{{ $oldOr('snmp_v3_username') }}" placeholder="{{ $isEdit ? 'Leave blank to keep' : '' }}">
                            @error('snmp_v3_username')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Auth Protocol</label>
                            <select name="snmp_v3_auth_protocol" class="form-select">
                                <option value="">None</option>
                                @foreach (['MD5', 'SHA', 'SHA256', 'SHA512'] as $p)
                                    <option value="{{ $p }}" @selected($oldOr('snmp_v3_auth_protocol') === $p)>{{ $p }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Auth Password</label>
                            <input type="password" name="snmp_v3_auth_password" class="form-control"
                                   value="{{ $oldOr('snmp_v3_auth_password') }}" placeholder="{{ $isEdit ? 'Leave blank to keep' : '' }}"
                                   autocomplete="new-password">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Privacy Protocol</label>
                            <select name="snmp_v3_priv_protocol" class="form-select">
                                <option value="">None</option>
                                @foreach (['DES', 'AES128', 'AES192', 'AES256'] as $p)
                                    <option value="{{ $p }}" @selected($oldOr('snmp_v3_priv_protocol') === $p)>{{ $p }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Privacy Password</label>
                            <input type="password" name="snmp_v3_priv_password" class="form-control"
                                   value="{{ $oldOr('snmp_v3_priv_password') }}" placeholder="{{ $isEdit ? 'Leave blank to keep' : '' }}"
                                   autocomplete="new-password">
                        </div>
                    </div>

                    <h6 class="text-uppercase text-muted small mb-3">Monitoring</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <label class="form-label">Interval <span class="text-danger">*</span></label>
                            <select name="monitoring_interval_seconds" class="form-select">
                                @foreach ([30 => '30 seconds', 60 => '1 minute', 300 => '5 minutes', 600 => '10 minutes'] as $sec => $label)
                                    <option value="{{ $sec }}" @selected($oldOr('monitoring_interval_seconds', 300) == $sec)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">CPU Threshold % <span class="text-danger">*</span></label>
                            <input type="number" name="cpu_threshold" class="form-control"
                                   value="{{ $oldOr('cpu_threshold', 80) }}" min="1" max="100">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Memory Threshold % <span class="text-danger">*</span></label>
                            <input type="number" name="memory_threshold" class="form-control"
                                   value="{{ $oldOr('memory_threshold', 85) }}" min="1" max="100">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label d-block">Options</label>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_monitoring_enabled" id="is_monitoring_enabled" value="1"
                                       @checked($oldOr('is_monitoring_enabled', true) === true || $oldOr('is_monitoring_enabled') === '1')>
                                <label class="form-check-label" for="is_monitoring_enabled">Monitoring enabled</label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="is_simulated" id="is_simulated" value="1"
                                       @checked($oldOr('is_simulated') === true || $oldOr('is_simulated') === '1')>
                                <label class="form-check-label" for="is_simulated">
                                    Simulated device <i class="bi bi-info-circle" title="Mark simulator devices so the dashboard can distinguish them"></i>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('admin.devices.index') }}" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i> {{ $isEdit ? 'Update Device' : 'Register Device' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const versionSelect = document.getElementById('snmp_version');
    const v3Fields = document.getElementById('v3-fields');
    const communityField = document.getElementById('community-field');

    function syncSnmpFields() {
        const isV3 = versionSelect.value === '3';
        v3Fields.classList.toggle('d-none', !isV3);
        communityField.style.display = isV3 ? 'none' : '';
    }
    versionSelect.addEventListener('change', syncSnmpFields);
    syncSnmpFields();
</script>
@endpush
