@extends('layouts.app', [
    'title' => $title ?? 'Rincian Eksekutif',
    'sidebar' => true,
    'activeRoute' => 'es',
    'dashboardRoute' => 'admin.dashboard',
])

@php
    $period = $data['period'];
    $kpi = $data['kpi'];
    $money = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
@endphp

@section('content')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <h3 class="mb-1"><i class="bi bi-diagram-3 me-2"></i>{{ $data['title'] }}</h3>
        <p class="text-muted mb-0 small">Periode {{ $period['from'] }} &ndash; {{ $period['to'] }} ({{ $period['label'] }})</p>
    </div>
    <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.es', ['from' => $period['from'], 'to' => $period['to']]) }}">&larr; Kembali ke Dashboard</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="card shadow-sm border-0 h-100"><div class="card-body py-2"><div class="small text-muted">Omzet</div><div class="fw-bold">{{ $money($kpi['revenue']['value']) }}</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card shadow-sm border-0 h-100"><div class="card-body py-2"><div class="small text-muted">Transaksi Selesai</div><div class="fw-bold">{{ number_format((float) $kpi['transactions']['value'], 0, ',', '.') }}</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card shadow-sm border-0 h-100"><div class="card-body py-2"><div class="small text-muted">Rata-rata Nilai</div><div class="fw-bold">{{ $money($kpi['avg_order_value']['value']) }}</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card shadow-sm border-0 h-100"><div class="card-body py-2"><div class="small text-muted">Pembatalan</div><div class="fw-bold">{{ number_format((float) $kpi['cancellation_rate']['value'], 2, ',', '.') }}%</div><div class="small text-muted">{{ $kpi['cancellation_rate']['cancelled'] ?? 0 }} dari {{ $kpi['cancellation_rate']['total'] ?? 0 }} transaksi</div></div></div></div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="card shadow-sm border-0 h-100"><div class="card-body py-2"><div class="small text-muted">Laba Kotor (Est.)</div><div class="fw-bold">{{ $money($kpi['gross_profit']['value'] ?? 0) }}</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card shadow-sm border-0 h-100"><div class="card-body py-2"><div class="small text-muted">Margin Kotor (Est.)</div><div class="fw-bold">{{ number_format((float) ($kpi['gross_margin']['value'] ?? 0), 2, ',', '.') }}%</div></div></div></div>
</div>

@if(!empty($data['by_category']))
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-white fw-semibold">Rincian per Kategori Produk</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead><tr><th>Kategori</th><th class="text-end">Transaksi</th><th class="text-end">Qty</th><th class="text-end">Omzet</th><th class="text-end">HPP</th><th class="text-end">Laba Kotor</th></tr></thead>
                <tbody>
                @foreach($data['by_category'] as $row)
                    <tr>
                        <td>{{ $row['category'] }}</td>
                        <td class="text-end">{{ number_format($row['transactions'], 0, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($row['qty'], 0, ',', '.') }}</td>
                        <td class="text-end">{{ $money($row['revenue']) }}</td>
                        <td class="text-end">{{ $money($row['cogs'] ?? 0) }}</td>
                        <td class="text-end">{{ $money($row['profit'] ?? $row['revenue']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if(collect($data['by_category'])->sum('missing_cost') > 0)
            <div class="card-footer bg-white small text-muted">Sebagian produk belum punya harga pokok (cost_price), jadi HPP dihitung 0 dan laba tampak lebih besar. Isi cost_price lewat persetujuan restock atau seeder harga.</div>
        @endif
    </div>
@endif

@if(!empty($data['by_day']))
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-white fw-semibold">Rincian per Hari</div>
        <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
            <table class="table table-sm table-striped mb-0 align-middle">
                <thead><tr><th>Tanggal</th><th class="text-end">Transaksi</th><th class="text-end">Omzet</th></tr></thead>
                <tbody>
                @foreach($data['by_day'] as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td class="text-end">{{ number_format($row['transactions'], 0, ',', '.') }}</td>
                        <td class="text-end">{{ $money($row['revenue']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if(!empty($data['transactions']))
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-white fw-semibold d-flex justify-content-between"><span>Daftar Transaksi (maks. 200 terbaru)</span><span class="small text-muted">{{ count($data['transactions']) }} baris</span></div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead><tr><th>No.</th><th>Tanggal</th><th>Pelanggan</th><th>Staf</th><th>Pembayaran</th><th>Status</th><th class="text-end">Total</th></tr></thead>
                <tbody>
                @foreach($data['transactions'] as $row)
                    <tr>
                        <td class="text-nowrap">{{ $row['number'] }}</td>
                        <td class="text-nowrap">{{ $row['date'] }}</td>
                        <td>{{ $row['customer'] }}</td>
                        <td>{{ $row['employee'] }}</td>
                        <td>{{ $row['payment_method'] }}</td>
                        <td>
                            <span class="lm-badge lm-badge--{{ $row['status'] === 'completed' ? 'safe' : ($row['status'] === 'cancelled' ? 'danger' : 'warning') }}">{{ $row['status_label'] }}</span>
                            @if($row['cancel_reason'])
                                <div class="small text-muted">{{ $row['cancel_reason'] }}</div>
                            @endif
                            @if($row['status'] === 'pending' && $row['age_hours'] !== null)
                                <div class="small text-muted">{{ $row['age_hours'] }} jam menunggu</div>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">{{ $money($row['total']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if(!empty($data['products']))
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-white fw-semibold">Produk dengan Stok Kritis</div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead><tr><th>Produk</th><th>Kategori</th><th class="text-end">Stok</th><th class="text-end">Ambang</th><th class="text-end">Harga</th></tr></thead>
                <tbody>
                @foreach($data['products'] as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ $row['category'] }}</td>
                        <td class="text-end"><span class="lm-badge lm-badge--danger">{{ $row['stock'] }}</span></td>
                        <td class="text-end">{{ $row['threshold'] }}</td>
                        <td class="text-end">{{ $money($row['price']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if(!empty($data['supplier']))
    @php($supplier = $data['supplier'])
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-white fw-semibold d-flex justify-content-between">
            <span>Peringkat Pemasok &mdash; Skor V SAW</span>
            <span class="small text-muted">{{ $supplier['run_name'] ?? 'Belum ada run' }} @if($supplier['created_at']) &middot; {{ $supplier['created_at'] }} @endif</span>
        </div>
        @if(!empty($supplier['items']))
            <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead><tr><th>Peringkat</th><th>Pemasok</th><th class="text-end">Skor V</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach($supplier['items'] as $index => $row)
                        <tr>
                            <td>#{{ $row['rank'] ?: $index + 1 }}</td>
                            <td>{{ $row['label'] }}</td>
                            <td class="text-end">{{ number_format($row['score'], 4, ',', '.') }}</td>
                            <td>
                                @if($row['low'])
                                    <span class="lm-badge lm-badge--danger">Rendah (&lt; {{ number_format($row['low_threshold'], 2, ',', '.') }})</span>
                                @else
                                    <span class="lm-badge lm-badge--safe">Baik</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="card-body small text-muted">Belum ada analisis DSS SAW. Jalankan analisis DSS terlebih dahulu.</div>
        @endif
    </div>
@endif
@endsection
