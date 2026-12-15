@php
    $isStaff = Auth::user()->role === 'staff';
    $isAdmin = Auth::user()->role === 'admin';
    $staffDashboardUrl = route('staff.dashboard');
    $adminDashboardUrl = route('admin.dashboard');
    $activeRouteName = $activeRoute ?? request()->route()?->getName();
    $isPetaMateri = $activeRouteName === 'materi.peta';
    $isTransaksi = str_starts_with((string) $activeRouteName, 'staff.transaksi');
    $isSupplierMaster = str_starts_with((string) $activeRouteName, 'supplier.master');
    $isStaffDss = str_starts_with((string) $activeRouteName, 'staff.dss') || str_starts_with((string) $activeRouteName, 'dss.suppliers');
    $isAdminDss = str_starts_with((string) $activeRouteName, 'admin.dss');
    $isAdminEs = str_starts_with((string) $activeRouteName, 'admin.es');
    $isAdminEis = str_starts_with((string) $activeRouteName, 'admin.eis');
    $isStaffEis = str_starts_with((string) $activeRouteName, 'staff.eis');
    $isAdminKms = str_starts_with((string) $activeRouteName, 'admin.kms');
    $isStaffKms = str_starts_with((string) $activeRouteName, 'staff.kms');
    $isSettings = str_starts_with((string) $activeRouteName, 'settings.');
@endphp

<div class="sidebar-header">
    <a href="{{ $isAdmin ? route('admin.dashboard') : route('staff.dashboard') }}" class="sidebar-brand d-flex align-items-center gap-2">
        @include('layouts.lamamora-logo', ['height' => 34])
        <span>La Mamora.</span>
    </a>
    <div class="d-flex align-items-center gap-2 mt-2">
        <x-ui.avatar :name="Auth::user()->name" size="sm" />
        <span class="badge ui-badge bg-primary">{{ Auth::user()->role_label }}</span>
    </div>
</div>

<nav class="sidebar-nav" aria-label="Main navigation">
    <div class="nav-section">
        <div class="nav-section-label">Utama</div>
        @if($isStaff)
            <a href="{{ $staffDashboardUrl }}#dashboard" data-tab="dashboard" class="nav-link {{ ($activeRouteName === 'staff.dashboard' && !request()->routeIs('staff.riwayat-stok')) ? 'active' : '' }}" data-dashboard-link="true" data-section="dashboard">
                <i class="bi bi-speedometer2"></i><span>Dashboard</span>
            </a>
        @else
            <a href="{{ $adminDashboardUrl }}#dashboard" data-tab="dashboard" class="nav-link {{ $activeRouteName === 'admin.dashboard' ? 'active' : '' }}" data-dashboard-link="true" data-section="dashboard">
                <i class="bi bi-speedometer2"></i><span>Dashboard</span>
            </a>
        @endif
        <a href="{{ route('materi.peta') }}" class="nav-link {{ $isPetaMateri ? 'active' : '' }}">
            <i class="bi bi-diagram-3"></i> Peta Materi
        </a>
    </div>

    <div class="nav-section">
        <div class="nav-section-label">1 · TPS — Pemrosesan Transaksi</div>
        <a href="{{ route('staff.transaksi') }}" class="nav-link {{ $isTransaksi ? 'active' : '' }}">
            <i class="bi bi-receipt"></i> Transaksi Penjualan
        </a>
        <a href="{{ route('toko.index') }}" class="nav-link" target="_blank" rel="noopener">
            <i class="bi bi-shop"></i> Katalog Toko
        </a>
    </div>

    <div class="nav-section">
        <div class="nav-section-label">2 · OAS — Otomasi Perkantoran</div>
        @if($isStaff)
            <a href="{{ $staffDashboardUrl }}#monitoring-stok" data-tab="monitoring-stok" class="nav-link" data-dashboard-link="true" data-section="monitoring-stok">
                <i class="bi bi-box-seam"></i><span>Monitoring Stok</span>
            </a>
            <a href="{{ $staffDashboardUrl }}#pengajuan-restock" data-tab="pengajuan-restock" class="nav-link" data-dashboard-link="true" data-section="pengajuan-restock">
                <i class="bi bi-plus-square"></i><span>Pengajuan Restock</span>
            </a>
            <a href="{{ route('staff.riwayat-stok') }}" class="nav-link {{ request()->routeIs('staff.riwayat-stok') ? 'active' : '' }}">
                <i class="bi bi-clock-history"></i><span>Riwayat Stok</span>
            </a>
        @else
            <a href="{{ $adminDashboardUrl }}#stok-realtime" class="nav-link" data-dashboard-link="true" data-section="stok-realtime">
                <i class="bi bi-box-seam"></i><span>Monitoring Stok</span>
            </a>
            <a href="{{ $adminDashboardUrl }}#persetujuan-restock" class="nav-link" data-dashboard-link="true" data-section="persetujuan-restock">
                <i class="bi bi-clipboard-check"></i> Persetujuan Restock
            </a>
            <a href="{{ $adminDashboardUrl }}#kelola-produk" class="nav-link" data-dashboard-link="true" data-section="kelola-produk">
                <i class="bi bi-tags"></i> Kelola Produk
            </a>
            <a href="{{ $adminDashboardUrl }}#riwayat-stok" class="nav-link" data-dashboard-link="true" data-section="riwayat-stok">
                <i class="bi bi-clock-history"></i><span>Riwayat Stok</span>
            </a>
        @endif
        <a href="{{ route('supplier.master') }}" class="nav-link {{ $isSupplierMaster ? 'active' : '' }}">
            <i class="bi bi-truck"></i> Master Supplier
        </a>
    </div>

    <div class="nav-section">
        <div class="nav-section-label">3 · MIS — Informasi Manajemen</div>
        @if($isAdmin)
            <a href="{{ $adminDashboardUrl }}#analisis-mis" class="nav-link" data-dashboard-link="true" data-section="analisis-mis">
                <i class="bi bi-graph-up-arrow"></i> Analisis Penjualan
            </a>
            <a href="{{ $adminDashboardUrl }}#riwayat-stok" class="nav-link" data-dashboard-link="true" data-section="riwayat-stok">
                <i class="bi bi-journal-text"></i> Audit Trail Restock
            </a>
        @else
            <a href="{{ $staffDashboardUrl }}#dashboard" class="nav-link" data-dashboard-link="true" data-section="dashboard">
                <i class="bi bi-graph-up-arrow"></i> Ringkasan Operasional
            </a>
        @endif
    </div>

    <div class="nav-section">
        <div class="nav-section-label">4 · DSS — Pendukung Keputusan</div>
        <a href="{{ route('staff.dss') }}" class="nav-link {{ $isStaffDss ? 'active' : '' }}">
            <i class="bi bi-clipboard-data"></i> Penilaian Pemasok
        </a>
        @if($isAdmin)
            <a href="{{ route('admin.dss') }}" class="nav-link {{ $isAdminDss ? 'active' : '' }}">
                <i class="bi bi-calculator"></i> Analisis DSS
            </a>
        @endif
    </div>

    <div class="nav-section">
        <div class="nav-section-label">5 · ES - Sistem Pakar</div>
        @if($isAdmin)
            <a href="{{ route('admin.es.rules.index') }}" class="nav-link {{ request()->routeIs('admin.es.rules.*') ? 'active' : '' }}">
                <i class="bi bi-magic"></i> Aturan Pakar
            </a>
        @else
            <span class="nav-link disabled text-muted" aria-disabled="true">
                <i class="bi bi-magic"></i> Aturan Pakar
                <span class="badge bg-secondary ms-auto">Manager</span>
            </span>
        @endif
    </div>

    <div class="nav-section">
        <div class="nav-section-label">6 · EIS - Informasi Eksekutif</div>
        @if($isAdmin)
            <a href="{{ route('admin.es') }}" class="nav-link {{ $isAdminEs && !request()->routeIs('admin.es.rules.*') ? 'active' : '' }}">
                <i class="bi bi-speedometer"></i> Dashboard Eksekutif
            </a>
            <a href="{{ route('admin.eis') }}" class="nav-link {{ $isAdminEis ? 'active' : '' }}">
                <i class="bi bi-people"></i> EIS Kinerja Staf
            </a>
        @endif
        @if($isStaff)
            <a href="{{ route('staff.eis.index') }}" class="nav-link {{ $isStaffEis ? 'active' : '' }}">
                <i class="bi bi-person-badge"></i> Kinerja Saya
            </a>
        @endif
    </div>

    <div class="nav-section">
        <div class="nav-section-label">7 · KMS — Manajemen Pengetahuan</div>
        @if($isStaff || $isAdmin)
            <a href="{{ route('staff.kms.index') }}" class="nav-link {{ $isStaffKms ? 'active' : '' }}">
                <i class="bi bi-journal-bookmark"></i> Pusat Pengetahuan
            </a>
        @endif
        @if($isAdmin)
            <a href="{{ route('admin.kms') }}" class="nav-link {{ $isAdminKms ? 'active' : '' }}">
                <i class="bi bi-journal-text"></i> Kelola Pengetahuan
            </a>
        @endif
    </div>

    <div class="nav-section">
        <div class="nav-section-label">Akun</div>
        <a href="{{ route('settings.index') }}" class="nav-link {{ $isSettings ? 'active' : '' }}">
            <i class="bi bi-gear"></i> Pengaturan
        </a>
    </div>
</nav>

