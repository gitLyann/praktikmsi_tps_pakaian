@extends('layouts.app', [
    'title' => 'Transaksi Penjualan',
    'sidebar' => true,
    'activeRoute' => 'staff.transaksi',
    'dashboardRoute' => auth()->user()?->role === 'admin' ? 'admin.dashboard' : 'staff.dashboard',
    'topbarEyebrow' => '1 - TPS',
])

@section('content')
<div class="card shadow-sm border-0">
    <div class="card-header bg-primary text-white fw-bold d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><i class="bi bi-receipt me-2"></i>Transaksi Penjualan (TPS)</span>
        <span class="badge bg-white text-primary">{{ $transactions->total() }} transaksi</span>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">
            Halaman ini menampilkan data transaksi penjualan (read-only) untuk kebutuhan pemrosesan dan pemantauan transaksi harian.
        </p>

        <form method="GET" action="{{ route('staff.transaksi') }}" class="row g-2 align-items-end mb-3">
            <div class="col-12 col-md-3">
                <label for="dari" class="form-label small text-muted mb-1">Dari Tanggal</label>
                <input type="date" id="dari" name="dari" class="form-control" value="{{ $filters['dari'] }}">
            </div>
            <div class="col-12 col-md-3">
                <label for="sampai" class="form-label small text-muted mb-1">Sampai Tanggal</label>
                <input type="date" id="sampai" name="sampai" class="form-control" value="{{ $filters['sampai'] }}">
            </div>
            <div class="col-12 col-md-3">
                <label for="status" class="form-label small text-muted mb-1">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="">Semua status</option>
                    @foreach(($statusOptions ?? \App\Models\Transaction::STATUS_LABELS) as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
                <a href="{{ route('staff.transaksi') }}" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>

        <x-ui.table label="Daftar transaksi penjualan">
            <table class="table table-bordered table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Tanggal</th>
                        <th>Pelanggan</th>
                        <th class="text-end">Total</th>
                        <th>Metode Bayar</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Jumlah Item</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $transaction)
                        <tr>
                            <td class="text-nowrap">{{ optional($transaction->date)->format('d/m/Y H:i') ?? '-' }}</td>
                            <td>{{ $transaction->customer->name ?? 'Pelanggan' }}</td>
                            <td class="text-end">Rp {{ number_format((float) $transaction->total, 0, ',', '.') }}</td>
                            <td>{{ $transaction->payment_method_label ?? '-' }}</td>
                            <td class="text-center">
                                @php($st = $transaction->status)
                                @if($st === \App\Models\Transaction::STATUS_COMPLETED)
                                    <span class="badge bg-success">Selesai</span>
                                @elseif($st === \App\Models\Transaction::STATUS_CANCELLED)
                                    <span class="badge bg-danger">Dibatalkan</span>
                                @elseif($st === \App\Models\Transaction::STATUS_PROCESSING)
                                    <span class="badge bg-primary">Diproses</span>
                                @else
                                    <span class="badge bg-warning text-dark">Menunggu konfirmasi</span>
                                @endif
                            </td>
                            <td class="text-center">{{ $transaction->details_count }}</td>
                            <td class="text-center text-nowrap">
                                <a href="{{ route('staff.transaksi.show', $transaction) }}" class="btn btn-outline-primary btn-sm mb-1">
                                    <i class="bi bi-eye me-1"></i>Detail
                                </a>
                                @if(auth()->user()?->role === 'staff')
                                    @if($transaction->status === \App\Models\Transaction::STATUS_PENDING)
                                        <form method="POST" action="{{ route('staff.transaksi.confirm', $transaction) }}" class="d-inline" data-tx-confirm-form data-tx-action="confirm" data-tx-id="{{ $transaction->id }}" data-tx-customer="{{ $transaction->customer->name ?? 'Pelanggan' }}" data-tx-total="Rp {{ number_format((float) $transaction->total, 0, ',', '.') }}">
                                            @csrf
                                            <button type="button" class="btn btn-success btn-sm mb-1" data-tx-confirm-trigger>
                                                <i class="bi bi-check2-circle me-1"></i>Konfirmasi
                                            </button>
                                        </form>
                                    @elseif($transaction->status === \App\Models\Transaction::STATUS_PROCESSING)
                                        <form method="POST" action="{{ route('staff.transaksi.complete', $transaction) }}" class="d-inline" data-tx-confirm-form data-tx-action="complete" data-tx-id="{{ $transaction->id }}" data-tx-customer="{{ $transaction->customer->name ?? 'Pelanggan' }}" data-tx-total="Rp {{ number_format((float) $transaction->total, 0, ',', '.') }}">
                                            @csrf
                                            <button type="button" class="btn btn-primary btn-sm mb-1" data-tx-confirm-trigger>
                                                <i class="bi bi-bag-check me-1"></i>Selesaikan
                                            </button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Belum ada transaksi pada filter ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </x-ui.table>

        <div class="mt-3">
            {{ $transactions->links() }}
        </div>
    </div>
</div>

<x-kms.related feature="transaksi" class="mt-4" />

@include('partials.tx-confirm-modal')
@endsection
