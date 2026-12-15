{{-- Shared Riwayat Stok UI (dashboard manager section / staff page).
     $auditTrail: Collection<RestockRequest>. $canMutate: bool (manager/admin only, default false). --}}
@php $canMutate = $canMutate ?? false; @endphp
<div class="card shadow-sm border-0">
    <div class="card-header bg-dark text-white fw-bold d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="bi bi-journal-text me-2"></i>Riwayat Pengajuan &amp; Status Approval</h5>
        <span class="badge bg-light text-dark">{{ $auditTrail->count() }} catatan</span>
    </div>
    <div class="card-body">
        <x-ui.table label="Riwayat pengajuan restock">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Tanggal</th>
                        <th>Produk / Pemasok</th>
                        <th>Pengaju (Staff)</th>
                        <th class="text-center">Jumlah</th>
                        <th class="text-end">Harga / Total</th>
                        <th>Lead Time / ETA</th>
                        <th class="text-center">Status</th>
                        <th>Catatan / Selisih</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($auditTrail as $log)
                        <tr>
                            <td class="text-nowrap">{{ $log->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
                            <td>
                                <span class="fw-semibold">{{ $log->product->name ?? 'Produk N/A' }}</span>
                                <small class="text-muted d-block">{{ $log->supplier->name ?? 'Pemasok: -' }}</small>
                            </td>
                            <td>
                                {{ $log->employee->name ?? 'Staff N/A' }}
                                @if(optional($log->employee)->position)
                                    <div class="text-muted small">{{ $log->employee->position }}</div>
                                @endif
                            </td>
                            <td class="text-center">{{ $log->jumlah_restock }} pcs</td>
                            <td class="text-end">
                                @if($log->supplier_unit_cost !== null)
                                    <div>Rp {{ number_format((float) $log->supplier_unit_cost, 0, ',', '.') }}</div>
                                    <small class="text-muted">Total: Rp {{ number_format((float) $log->supplier_unit_cost * (int) $log->jumlah_restock, 0, ',', '.') }}</small>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                @if($log->supplier_lead_time_days)
                                    <span class="d-block">{{ (int) $log->supplier_lead_time_days }} hari</span>
                                    <small class="text-muted">ETA: {{ $log->created_at?->copy()->addDays((int) $log->supplier_lead_time_days)?->format('d/m/Y') ?? '-' }}</small>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($log->status === 'pending')
                                    <span class="badge bg-warning text-dark">Pending</span>
                                @elseif($log->status === 'approved')
                                    <span class="badge bg-success">Approved</span>
                                @else
                                    <span class="badge bg-danger">Rejected</span>
                                @endif
                            </td>
                            <td class="small">
                                @if($log->supplier_unit_cost !== null && $log->standard_unit_cost !== null)
                                    @if(abs((float) $log->supplier_unit_cost - (float) $log->standard_unit_cost) < 0.00001)
                                        <span class="text-success">Sesuai standar</span>
                                    @else
                                        @php($auditDiff = (float) $log->supplier_unit_cost - (float) $log->standard_unit_cost)
                                        @php($auditPct = (float) $log->standard_unit_cost > 0 ? ($auditDiff / (float) $log->standard_unit_cost * 100) : null)
                                        <span class="{{ $auditDiff > 0 ? 'text-danger' : 'text-info' }}">
                                            Selisih {{ $auditDiff > 0 ? '+' : '' }}Rp {{ number_format($auditDiff, 0, ',', '.') }}
                                            @if($auditPct !== null)
                                                ({{ $auditDiff > 0 ? '+' : '' }}{{ number_format($auditPct, 2, ',', '.') }}%)
                                            @endif
                                        </span>
                                        <div class="text-muted">Standar: Rp {{ number_format((float) $log->standard_unit_cost, 0, ',', '.') }}</div>
                                    @endif
                                @elseif($log->catatan)
                                    <span class="text-muted">Belum ada snapshot harga</span>
                                @endif
                                @if($log->supplier_price_note)
                                    <div class="text-warning-emphasis mt-1"><i class="bi bi-chat-left-text me-1"></i>{{ $log->supplier_price_note }}</div>
                                @endif
                                <div class="text-muted mt-1">{{ $log->catatan ?? '-' }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted">Belum ada aktivitas restock tercatat.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </x-ui.table>
    </div>
</div>
