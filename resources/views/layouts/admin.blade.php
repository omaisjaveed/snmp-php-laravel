<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') - {{ config('app.name') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root { --sidebar-w: 250px; }
        body { background-color: #f4f6f9; min-height: 100vh; }
        .sidebar {
            position: fixed; top: 0; left: 0; bottom: 0; width: var(--sidebar-w);
            background: #1b2130; color: #cfd3dc; padding-top: 0; z-index: 1030;
        }
        .sidebar .brand {
            display: flex; align-items: center; gap: .6rem;
            padding: 1rem 1.25rem; color: #fff; text-decoration: none;
            font-weight: 700; font-size: 1.05rem; border-bottom: 1px solid rgba(255,255,255,.08);
        }
        .sidebar .nav-link {
            color: #aeb4c2; padding: .65rem 1.25rem; display: flex; align-items: center; gap: .65rem;
        }
        .sidebar .nav-link:hover { color: #fff; background: rgba(255,255,255,.05); }
        .sidebar .nav-link.active { color: #fff; background: #2f80ed; border-right: 3px solid #9cc3f5; }
        .main { margin-left: var(--sidebar-w); }
        .topbar {
            background: #fff; border-bottom: 1px solid #e3e6ea;
            padding: .65rem 1.25rem; min-height: 56px;
        }
        .stat-card { border: 0; border-radius: .75rem; }
        .stat-card .icon-box {
            width: 46px; height: 46px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center; font-size: 1.3rem;
        }
        .badge-status-online { background-color: #198754; }
        .badge-status-offline { background-color: #dc3545; }
        .badge-status-unreachable { background-color: #fd7e14; }
        .badge-status-unknown { background-color: #6c757d; }
        .table > :not(caption) > * > * { vertical-align: middle; }
        @media (max-width: 991px) {
            .sidebar { display: none; }
            .main { margin-left: 0; }
        }
    </style>
    @stack('styles')
</head>
<body>
<nav class="sidebar">
    <a href="{{ route('admin.dashboard') }}" class="brand">
        <i class="bi bi-activity"></i> SNMP Monitor
    </a>
    <ul class="nav flex-column mt-2">
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
                <i class="bi bi-speedometer2"></i> Dashboard
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.devices.*') ? 'active' : '' }}" href="{{ route('admin.devices.index') }}">
                <i class="bi bi-hdd-network"></i> Devices
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link disabled" href="#" title="Phase 2">
                <i class="bi bi-router"></i> SNMP Tools
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ request()->routeIs('admin.alerts.*') ? 'active' : '' }}" href="{{ route('admin.alerts.index') }}">
                <i class="bi bi-bell"></i> Alerts
                <span class="badge bg-danger float-end" id="sidebar-alert-count">{{ $activeAlertCount ?? 0 }}</span>
            </a>
        </li>
    </ul>
</nav>

<div class="main">
    <header class="topbar d-flex align-items-center justify-content-between">
        <button class="btn btn-sm btn-outline-secondary d-lg-none" onclick="document.querySelector('.sidebar').style.display='block'">
            <i class="bi bi-list"></i>
        </button>
        <div class="d-none d-lg-block">
            <strong class="text-secondary">@yield('page_title', 'Network Monitoring Dashboard')</strong>
        </div>
        <div class="dropdown">
            <button class="btn btn-sm btn-light d-flex align-items-center gap-2" data-bs-toggle="dropdown">
                <i class="bi bi-person-circle fs-5"></i>
                <span class="d-none d-md-inline">{{ auth()->user()->name ?? '' }}</span>
                <i class="bi bi-chevron-down small"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><span class="dropdown-item-text small text-muted">{{ auth()->user()?->email }}</span></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item text-danger" href="#" onclick="event.preventDefault();document.getElementById('logout-form').submit();">
                        <i class="bi bi-box-arrow-right"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
        <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">@csrf</form>
    </header>

    <main class="p-4">
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle me-1"></i> {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle me-1"></i> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle me-1"></i> Please fix the highlighted fields.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @yield('content')
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
@stack('scripts')
</body>
</html>
