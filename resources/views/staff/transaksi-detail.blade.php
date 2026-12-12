@extends('layouts.app', [
    'title' => 'Detail Transaksi',
    'sidebar' => true,
    'activeRoute' => 'staff.transaksi',
    'dashboardRoute' => auth()->user()?->role === 'admin' ? 'admin.dashboard' : 'staff.dashboard',
    'topbarEyebrow' => '1 - TPS',
])

@section('content')
<div class="d-flex flex-column gap-3">
    <div>
        <a href="{{ route('staff.transaksi') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Transaksi
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-light fw-bold">Ringkasan Transaksi</div>
                <div class="card-body">
                    @if(session('success'))
                        <div class="alert alert-success py-2">{{ session('success') }}</div>
                    @endif
                    @if($errors->any())
                        <div class="alert alert-danger py-2 mb-2">
                            <ul class="mb-0 ps-3">@foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
                        </div>
                    @endif
                    <dl class="row mb-0 small">
                        <dt class="col-5">ID Transaksi</dt>
                        <dd class="col-7">#{{ $transaction->id }}</dd>
                        <dt class="col-5">Tanggal</dt>
                        <dd class="col-7">{{ optional($transaction->date)->format('d/m/Y H:i') ?? '-' }}</dd>
                        <dt class="col-5">Pelanggan</dt>
                        <dd class="col-7">{{ $transaction->customer->name ?? '-' }}</dd>
                        <dt class="col-5">Kasir/Staff</dt>
                        <dd class="col-7">{{ $transaction->employee->name ?? '-' }}</dd>
                        <dt class="col-5">Metode Bayar</dt>
                        <dd class="col-7">{{ $transaction->payment_method_label ?? '-' }}</dd>
                        <dt class="col-5">Status</dt>
                        <dd class="col-7">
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
                        </dd>
                        @if($transaction->confirmed_at)
                            <dt class="col-5">Dikonfirmasi pada</dt>
                            <dd class="col-7">{{ $transaction->confirmed_at->format('d/m/Y H:i') }}</dd>
                        @endif
                        @if($transaction->completed_at)
                            <dt class="col-5">Selesai pada</dt>
                            <dd class="col-7">{{ $transaction->completed_at->format('d/m/Y H:i') }}</dd>
                        @endif
                        @if($transaction->cancel_reason)
                            <dt class="col-5">Alasan batal</dt>
                            <dd class="col-7 text-danger">{{ $transaction->cancel_reason }}</dd>
                        @endif
                        <dt class="col-5">Total</dt>
                        <dd class="col-7 fw-semibold">Rp {{ number_format((float) $transaction->total, 0, ',', '.') }}</dd>
                    </dl>

                    @if(auth()->user()?->role === 'staff')
                        <hr>
                        <div class="d-flex flex-column gap-2">
                            @if($transaction->status === \App\Models\Transaction::STATUS_PENDING)
                                <form method="POST" action="{{ route('staff.transaksi.confirm', $transaction) }}" data-tx-confirm-form data-tx-action="confirm" data-tx-id="{{ $transaction->id }}" data-tx-customer="{{ $transaction->customer->name ?? '-' }}" data-tx-total="Rp {{ number_format((float) $transaction->total, 0, ',', '.') }}">
                                    @csrf
                                    <button type="button" class="btn btn-success w-100" data-tx-confirm-trigger>
                                        <i class="bi bi-check2-circle me-1"></i>Konfirmasi Pesanan
                                    </button>
                                </form>
                            @elseif($transaction->status === \App\Models\Transaction::STATUS_PROCESSING)
                                <form method="POST" action="{{ route('staff.transaksi.complete', $transaction) }}" data-tx-confirm-form data-tx-action="complete" data-tx-id="{{ $transaction->id }}" data-tx-customer="{{ $transaction->customer->name ?? '-' }}" data-tx-total="Rp {{ number_format((float) $transaction->total, 0, ',', '.') }}">
                                    @csrf
                                    <button type="button" class="btn btn-primary w-100" data-tx-confirm-trigger>
                                        <i class="bi bi-bag-check me-1"></i>Selesaikan Pesanan
                                    </button>
                                </form>
                            @endif

                            @if(in_array($transaction->status, [\App\Models\Transaction::STATUS_PENDING, \App\Models\Transaction::STATUS_PROCESSING], true))
                                <form method="POST" action="{{ route('staff.transaksi.cancel', $transaction) }}" class="border rounded p-2 bg-light" data-tx-confirm-form data-tx-action="cancel" data-tx-id="{{ $transaction->id }}" data-tx-customer="{{ $transaction->customer->name ?? '-' }}" data-tx-total="Rp {{ number_format((float) $transaction->total, 0, ',', '.') }}">
                                    @csrf
                                    <label class="form-label small fw-semibold mb-1">Batalkan pesanan</label>
                                    <p class="small text-muted mb-2">Alasan pembatalan akan diminta saat konfirmasi.</p>
                                    <button type="button" class="btn btn-outline-danger btn-sm w-100" data-tx-confirm-trigger>
                                        <i class="bi bi-x-circle me-1"></i>Batalkan
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-light fw-bold">Detail Pembayaran</div>
                <div class="card-body">
                    @if($transaction->payment)
                        <dl class="row mb-0 small">
                            <dt class="col-5">Kode Metode</dt>
                            <dd class="col-7">{{ $transaction->payment->method_code ?? '-' }}</dd>
                            <dt class="col-5">Label</dt>
                            <dd class="col-7">{{ $transaction->payment->method_label ?? '-' }}</dd>
                            <dt class="col-5">Referensi</dt>
                            <dd class="col-7">{{ $transaction->payment->reference_code ?? '-' }}</dd>
                            <dt class="col-5">No. HP (akhir)</dt>
                            <dd class="col-7">{{ $transaction->payment->phone_last4 ? '****' . $transaction->payment->phone_last4 : '-' }}</dd>
                            <dt class="col-5">Status Bayar</dt>
                            <dd class="col-7">{{ ucfirst($transaction->payment->status ?? '-') }}</dd>
                            <dt class="col-5">Kedaluwarsa</dt>
                            <dd class="col-7">{{ optional($transaction->payment->expires_at)->format('d/m/Y H:i') ?? '-' }}</dd>
                        </dl>
                    @else
                        <p class="text-muted mb-0">Belum ada detail pembayaran untuk transaksi ini.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-dark text-white fw-bold">
            <i class="bi bi-bag me-2"></i>Item Transaksi
        </div>
        <div class="card-body">
            <x-ui.table label="Detail item transaksi">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Produk</th>
                            <th class="text-center">Qty</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transaction->details as $detail)
                            <tr>
                                <td>{{ $detail->product->name ?? 'Produk' }}</td>
                                <td class="text-center">{{ $detail->quantity }}</td>
                                <td class="text-end">Rp {{ number_format((float) $detail->subtotal, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center text-muted">Tidak ada item transaksi.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table>
        </div>
    </div>
</div>
@include('partials.tx-confirm-modal')
@endsection
