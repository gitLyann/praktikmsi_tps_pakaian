@extends('layouts.app', [
    'title' => 'Analisis DSS - SAW',
    'sidebar' => true,
    'activeRoute' => 'dss',
    'dashboardRoute' => 'admin.dashboard'
])

@section('content')
    <div id="adminDss" data-dss>
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h3 class="mb-1">Analisis DSS (SAW)</h3>
                <p class="text-muted mb-0">
                    Bobot kriteria diisi langsung (total 100%), peringkat pemasok dihitung dengan metode SAW,
                    dan kebutuhan restock disimulasikan dari penjualan {{ $restock['days'] }} hari terakhir.
                </p>
            </div>
            <form method="POST" action="{{ route('admin.dss.run') }}">
                @csrf
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-play-circle me-1"></i>Jalankan &amp; Simpan Analisis
                </button>
            </form>
        </div>

        @if(session('success'))
            <div class="mb-3">
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="close" aria-label="Close"></button>
                </div>
            </div>
        @endif

        @if(session('error'))
            <x-ui.toast type="danger" class="mb-3">{{ session('error') }}</x-ui.toast>
        @endif

        {{-- Navigasi tab modul DSS --}}
        <x-ui.tabs
            :items="[
                ['id' => 'dss-ringkasan', 'label' => 'Ringkasan', 'icon' => 'bi bi-speedometer2', 'active' => true],
                ['id' => 'dss-bobot', 'label' => 'Bobot SAW', 'icon' => 'bi bi-sliders'],
                ['id' => 'dss-ranking', 'label' => 'Ranking SAW', 'icon' => 'bi bi-trophy'],
                ['id' => 'dss-restock', 'label' => 'Restock', 'icon' => 'bi bi-box-seam'],
                ['id' => 'dss-pemasok', 'label' => 'Pemasok', 'icon' => 'bi bi-truck'],
                ['id' => 'dss-riwayat', 'label' => 'Riwayat', 'icon' => 'bi bi-clock-history'],
            ]"
            dss
            class="mb-4"
        />

        {{-- ============================ RINGKASAN ============================ --}}
        <div data-dss-section="dss-ringkasan">
            <div class="row g-3 mb-4">
                <div class="col-12 col-md-4">
                    <div class="lm-stat-card">
                        <div class="lm-stat-icon {{ $restock['need_restock'] > 0 ? 'is-danger' : 'is-success' }}">
                            <i class="bi bi-box-seam"></i>
                        </div>
                        <div class="lm-stat-body">
                            <div class="lm-stat-label">Produk Perlu Restock</div>
                            <div class="lm-stat-value">{{ $restock['need_restock'] }}</div>
                            <div class="lm-stat-note">
                                dari {{ $restock['products'] }} produk dipantau &middot; saran total
                                {{ $restock['total_qty'] }} pcs
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="lm-stat-card">
                        <div class="lm-stat-icon is-info">
                            <i class="bi bi-truck"></i>
                        </div>
                        <div class="lm-stat-body">
                            <div class="lm-stat-label">Supplier Aktif</div>
                            <div class="lm-stat-value">{{ $activeSupplierCount }}</div>
                            <div class="lm-stat-note">
                                alternatif SAW: {{ count($suppliers) }} pemasok terdaftar
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="lm-stat-card">
                        <div class="lm-stat-icon is-warning">
                            <i class="bi bi-clock-history"></i>
                        </div>
                        <div class="lm-stat-body">
                            <div class="lm-stat-label">Analisis Terakhir</div>
                            <div class="lm-stat-value">
                                {{ $latestRun ? '#'.$latestRun->id : '-' }}
                            </div>
                            <div class="lm-stat-note">
                                @if($latestRun)
                                    {{ $latestRun->created_at?->format('d/m/Y H:i') }}
                                    &middot; {{ strtoupper((string) $latestRun->type) }}
                                @else
                                    Belum ada analisis yang disimpan.
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white fw-bold">
                    <h5 class="mb-0"><i class="bi bi-bar-chart-line me-2"></i>Ringkasan Bobot Kriteria (SAW)</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small mb-3">
                        Bobot diinput langsung oleh manager (total 100%). Metode SAW menormalisasi matriks keputusan lalu menjumlahkan
                        bobot x nilai ternormalisasi untuk menghasilkan skor preferensi V.
                    </p>
                    <div class="lm-metric-row mb-3">
                        <div class="lm-metric">
                            <div class="lm-metric-label">Jumlah Kriteria</div>
                            <div class="lm-metric-value">{{ count($criteria ?? []) }}</div>
                        </div>
                        <div class="lm-metric">
                            <div class="lm-metric-label">Total Bobot</div>
                            <div class="lm-metric-value {{ abs((float) ($weightForm['total_percent'] ?? 0) - 100) < 0.01 ? 'is-success' : 'is-danger' }}">{{ number_format((float) ($weightForm['total_percent'] ?? 0), 2) }}%</div>
                        </div>
                        <div class="lm-metric">
                            <div class="lm-metric-label">Pemasok Terbaik</div>
                            <div class="lm-metric-value is-success">{{ $saw['best_name'] ?? '-' }}</div>
                        </div>
                    </div>
                    <div class="lm-table-wrap">
                        <table class="table table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Kode</th>
                                    <th>Kriteria</th>
                                    <th>Tipe</th>
                                    <th>Bobot</th>
                                    <th>Bobot (%)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($saw['weights'] as $weight)
                                    <tr>
                                        <td class="lm-score">{{ $weight['code'] }}</td>
                                        <td>{{ $weight['name'] }}</td>
                                        <td>
                                            <span class="lm-badge {{ $weight['type'] === 'benefit' ? 'lm-badge-approved' : 'lm-badge-pending' }}">
                                                {{ $weight['type'] === 'benefit' ? 'Benefit' : 'Cost' }}
                                            </span>
                                        </td>
                                        <td class="lm-score">{{ number_format((float) $weight['weight'], 4) }}</td>
                                        <td class="lm-score">{{ number_format((float) $weight['weight_percent'], 2) }}%</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">Belum ada kriteria penilaian.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- ============================ BOBOT SAW ============================ --}}
        <div data-dss-section="dss-bobot" class="d-none">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-primary text-white fw-bold">
                    <h5 class="mb-0"><i class="bi bi-sliders me-2"></i>Input Bobot Kriteria (SAW)</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3">
                        Isi bobot tiap kriteria dalam persen. <strong>Total wajib 100%</strong>. Pilih tipe <em>benefit</em> (lebih besar lebih baik)
                        atau <em>cost</em> (lebih kecil lebih baik).
                    </p>

                    @if($errors->has('weights'))
                        <div class="alert alert-danger py-2">{{ $errors->first('weights') }}</div>
                    @endif

                    @if(($weightForm['criteria'] ?? []) === [])
                        <x-ui.empty-state icon="bi bi-sliders" title="Belum ada kriteria" description="Tambahkan kriteria DSS terlebih dahulu." />
                    @else
                        <form method="POST" action="{{ route('admin.dss.weights.store') }}" id="saw-weight-form">
                            @csrf
                            <div class="lm-table-wrap">
                                <table class="table table-bordered align-middle mb-3">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Kode</th>
                                            <th>Kriteria</th>
                                            <th style="width: 160px;">Tipe</th>
                                            <th style="width: 180px;">Bobot (%)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach(($weightForm['criteria'] ?? []) as $index => $criterion)
                                            <tr>
                                                <td class="lm-score">{{ $criterion['code'] ?? '' }}</td>
                                                <td>
                                                    {{ $criterion['name'] ?? '' }}
                                                    <input type="hidden" name="weights[{{ $index }}][criterion_id]" value="{{ $criterion['id'] }}">
                                                </td>
                                                <td>
                                                    <select class="form-select form-select-sm" name="weights[{{ $index }}][type]">
                                                        <option value="benefit" {{ ($criterion['type'] ?? 'benefit') === 'benefit' ? 'selected' : '' }}>Benefit</option>
                                                        <option value="cost" {{ ($criterion['type'] ?? 'benefit') === 'cost' ? 'selected' : '' }}>Cost</option>
                                                    </select>
                                                </td>
                                                <td>
                                                    <input type="number" step="0.01" min="0" max="100"
                                                        class="form-control form-control-sm text-end saw-weight-input"
                                                        name="weights[{{ $index }}][weight_percent]"
                                                        value="{{ old('weights.'.$index.'.weight_percent', $criterion['weight_percent'] ?? 0) }}"
                                                        required>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <th colspan="3" class="text-end">Total</th>
                                            <th class="text-end">
                                                <span id="saw-weight-total" class="fw-bold">{{ number_format((float) ($weightForm['total_percent'] ?? 0), 2) }}</span>%
                                                <span id="saw-weight-status" class="ms-2 small {{ abs((float) ($weightForm['total_percent'] ?? 0) - 100) < 0.01 ? 'text-success' : 'text-danger' }}">
                                                    {{ abs((float) ($weightForm['total_percent'] ?? 0) - 100) < 0.01 ? 'Valid' : 'Harus 100%' }}
                                                </span>
                                            </th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>

                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <p class="text-muted small mb-0">Rumus SAW: normalisasi benefit <code>r_ij = x_ij / max(x_ij)</code>, cost <code>r_ij = min(x_ij) / x_ij</code>, skor <code>V_i = &Sigma; (w_j x r_ij)</code>.</p>
                                <button type="submit" class="btn btn-primary" id="saw-weight-submit">
                                    <i class="bi bi-save me-1"></i>Simpan Bobot
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- ============================ RANKING SAW ============================ --}}
        <div data-dss-section="dss-ranking" class="d-none">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-primary text-white fw-bold">
                    <h5 class="mb-0"><i class="bi bi-trophy me-2"></i>Hasil Perhitungan SAW</h5>
                </div>
                <div class="card-body">
                    <div class="lm-metric-row mb-4">
                        <div class="lm-metric">
                            <div class="lm-metric-label">Metode</div>
                            <div class="lm-metric-value">SAW</div>
                        </div>
                        <div class="lm-metric">
                            <div class="lm-metric-label">Jumlah Alternatif</div>
                            <div class="lm-metric-value">{{ count($saw['scores'] ?? []) }}</div>
                        </div>
                        <div class="lm-metric">
                            <div class="lm-metric-label">Peringkat 1</div>
                            <div class="lm-metric-value is-success">{{ $saw['best_name'] ?? '-' }}</div>
                        </div>
                    </div>

                    @if(($saw['scores'] ?? []) === [])
                        <x-ui.empty-state icon="bi bi-clipboard-data" title="Belum ada skor pemasok" description="Isi skor penilaian pemasok (menu DSS Staf/Manager) agar perhitungan SAW bisa ditampilkan." />
                    @else
                        <h6 class="fw-bold mb-2">1. Matriks Keputusan (X)</h6>
                        <div class="lm-table-wrap mb-4">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Alternatif</th>
                                        @foreach(($saw['weights'] ?? []) as $w)
                                            <th class="text-center">{{ $w['code'] }} <small class="text-muted d-block">{{ $w['type'] }}</small></th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach(($saw['matrix'] ?? []) as $row)
                                        <tr>
                                            <th class="text-start">{{ $row['supplier_name'] ?? '-' }}</th>
                                            @foreach(($saw['weights'] ?? []) as $w)
                                                <td class="text-center lm-score">{{ number_format((float) ($row['values'][$w['criterion_id']] ?? 0), 2) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <h6 class="fw-bold mb-2">2. Normalisasi Matriks (R)</h6>
                        <div class="lm-table-wrap mb-4">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Alternatif</th>
                                        @foreach(($saw['weights'] ?? []) as $w)
                                            <th class="text-center">{{ $w['code'] }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach(($saw['normalized'] ?? []) as $row)
                                        <tr>
                                            <th class="text-start">{{ $row['supplier_name'] ?? '-' }}</th>
                                            @foreach(($saw['weights'] ?? []) as $w)
                                                <td class="text-center lm-score">{{ number_format((float) ($row['values'][$w['criterion_id']] ?? 0), 4) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <h6 class="fw-bold mb-2">3. Nilai Terbobot (w x r)</h6>
                        <div class="lm-table-wrap mb-4">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Alternatif</th>
                                        @foreach(($saw['weights'] ?? []) as $w)
                                            <th class="text-center">{{ $w['code'] }} <small class="text-muted d-block">{{ number_format((float) ($w['weight_percent'] ?? 0), 2) }}%</small></th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach(($saw['weighted'] ?? []) as $row)
                                        <tr>
                                            <th class="text-start">{{ $row['supplier_name'] ?? '-' }}</th>
                                            @foreach(($saw['weights'] ?? []) as $w)
                                                <td class="text-center lm-score">{{ number_format((float) ($row['values'][$w['criterion_id']] ?? 0), 6) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <h6 class="fw-bold mb-2">4. Hasil Akhir &amp; Ranking (V)</h6>
                        <div class="lm-table-wrap">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 90px;">Peringkat</th>
                                        <th>Pemasok</th>
                                        <th>Skor Preferensi (V)</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach(($saw['scores'] ?? []) as $score)
                                        <tr>
                                            <td><span class="lm-badge lm-badge-rank {{ ($score['rank'] ?? 0) === 1 ? 'is-top' : '' }}">#{{ $score['rank'] ?? '-' }}</span></td>
                                            <td>{{ $score['supplier_name'] ?? '-' }}</td>
                                            <td class="lm-score">{{ number_format((float) ($score['score'] ?? 0), 6) }}</td>
                                            <td>
                                                @if(!empty($score['is_best']))
                                                    <span class="lm-badge lm-badge-approved">Terbaik (V terbesar)</span>
                                                @else
                                                    <span class="lm-badge lm-badge-neutral">Alternatif</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white fw-bold">
                    <h5 class="mb-0"><i class="bi bi-table me-2"></i>Data Skor Penilaian Pemasok</h5>
                </div>
                <div class="card-body">
                    @if(($suppliers ?? []) === [])
                        <x-ui.empty-state icon="bi bi-truck" title="Belum ada pemasok" description="Data pemasok dipakai sebagai alternatif dalam SAW." />
                    @else
                        <div class="lm-table-wrap">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Pemasok</th>
                                        @foreach($criteria as $criterion)
                                            <th class="text-center">{{ $criterion['code'] }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($suppliers as $supplierRow)
                                        <tr>
                                            <th class="text-start">{{ $supplierRow['supplier_name'] }}</th>
                                            @foreach($supplierRow['scores'] as $scoreRow)
                                                <td class="text-center lm-score">{{ $scoreRow['score'] !== null ? number_format((float) $scoreRow['score'], 2) : '-' }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- ============================ RESTOCK ============================ --}}
        <div data-dss-section="dss-restock" class="d-none">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-primary text-white fw-bold">
                    <h5 class="mb-0"><i class="bi bi-box-seam me-2"></i>Rekomendasi Restock</h5>
                </div>
                <div class="card-body">
                    <div class="lm-metric-row mb-4">
                        <div class="lm-metric">
                            <div class="lm-metric-label">Produk Dipantau</div>
                            <div class="lm-metric-value">{{ $restock['products'] }}</div>
                        </div>
                        <div class="lm-metric">
                            <div class="lm-metric-label">Perlu Restock</div>
                            <div class="lm-metric-value {{ $restock['need_restock'] > 0 ? 'is-danger' : 'is-success' }}">
                                {{ $restock['need_restock'] }}
                            </div>
                        </div>
                        <div class="lm-metric">
                            <div class="lm-metric-label">Total Saran Qty</div>
                            <div class="lm-metric-value">{{ $restock['total_qty'] }}</div>
                        </div>
                        <div class="lm-metric">
                            <div class="lm-metric-label">Estimasi Biaya</div>
                            <div class="lm-metric-value">Rp {{ number_format($restock['total_cost'], 0, ',', '.') }}</div>
                        </div>
                    </div>

                    @if(($restock['items'] ?? collect()) === [] || (is_countable($restock['items'] ?? []) && count($restock['items'] ?? []) === 0))
                        <div class="lm-empty">
                            <i class="bi bi-box-seam"></i>
                            <div class="lm-empty-title">Belum ada produk yang dipantau</div>
                            <div class="lm-empty-text">Rekomendasi restock butuh data produk dan penawaran pemasok.</div>
                        </div>
                    @else
                        <div class="lm-table-wrap">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Produk</th>
                                        <th>Pemasok</th>
                                        <th>Stok</th>
                                        <th>Rata-rata/Hari</th>
                                        <th>Safety Stock</th>
                                        <th>Reorder Point</th>
                                        <th>Saran Qty</th>
                                        <th>Estimasi Biaya</th>
                                        <th>Status</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($restock['items'] as $item)
                                        <tr>
                                            <td>{{ $item['product_name'] }}</td>
                                            <td>{{ $item['supplier_name'] ?? '-' }}</td>
                                            <td class="lm-score">{{ $item['current_stock'] }}</td>
                                            <td class="lm-score">{{ number_format($item['avg_daily_sales'], 2) }}</td>
                                            <td class="lm-score">{{ $item['safety_stock'] }}</td>
                                            <td class="lm-score">{{ $item['reorder_point'] }}</td>
                                            <td class="lm-score">{{ $item['recommended_qty'] }}</td>
                                            <td class="lm-score">Rp {{ number_format($item['estimated_cost'], 0, ',', '.') }}</td>
                                            <td>
                                                @if($item['needs_restock'])
                                                    <span class="lm-badge lm-badge-rejected">Perlu Restock</span>
                                                @else
                                                    <span class="lm-badge lm-badge-approved">Aman</span>
                                                @endif
                                            </td>
                                            <td class="text-end">
                                                <form method="POST" action="{{ route('admin.dss.restock.store') }}" class="d-inline">
                                                    @csrf
                                                    <input type="hidden" name="product_id" value="{{ $item['product_id'] }}">
                                                    <input type="hidden" name="jumlah_restock" value="{{ max(1, (int) $item['recommended_qty']) }}">
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                                        <i class="bi bi-send me-1"></i>Buat Pengajuan
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white fw-bold">
                    <h5 class="mb-0"><i class="bi bi-clipboard-check me-2"></i>Pengajuan Restock dari DSS</h5>
                </div>
                <div class="card-body">
                    @if($restockRequests->isEmpty())
                        <x-ui.empty-state
                            icon="bi bi-send"
                            title="Belum ada pengajuan restock dari DSS"
                            description='Klik "Buat Pengajuan" pada tabel rekomendasi di atas.'
                        />
                    @else
                        <div class="lm-table-wrap">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Produk</th>
                                        <th>Pemasok</th>
                                        <th>Qty</th>
                                        <th>Status</th>
                                        <th>Dibuat</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($restockRequests as $restockRequest)
                                        <tr>
                                            <td class="lm-score">{{ $restockRequest->id }}</td>
                                            <td>{{ $restockRequest->product?->name ?? '-' }}</td>
                                            <td>{{ $restockRequest->supplier?->name ?? '-' }}</td>
                                            <td class="lm-score">{{ $restockRequest->jumlah_restock }}</td>
                                            <td>
                                                <span class="lm-badge {{ $restockRequest->status === 'approved' ? 'lm-badge-approved' : ($restockRequest->status === 'rejected' ? 'lm-badge-rejected' : 'lm-badge-pending') }}">
                                                    {{ ucfirst($restockRequest->status) }}
                                                </span>
                                            </td>
                                            <td>{{ $restockRequest->created_at?->format('d/m/Y H:i') }}</td>
                                            <td class="text-end">
                                                @if($restockRequest->status === 'pending')
                                                    <form method="POST" action="{{ route('admin.restock.update', $restockRequest->id) }}" class="d-inline">
                                                        @csrf
                                                        @method('PUT')
                                                        <input type="hidden" name="status" value="approved">
                                                        <button type="submit" class="btn btn-sm btn-success">
                                                            <i class="bi bi-check-lg me-1"></i>Setujui
                                                        </button>
                                                    </form>
                                                    <form method="POST" action="{{ route('admin.restock.update', $restockRequest->id) }}" class="d-inline">
                                                        @csrf
                                                        @method('PUT')
                                                        <input type="hidden" name="status" value="rejected">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            <i class="bi bi-x-lg me-1"></i>Tolak
                                                        </button>
                                                    </form>
                                                @else
                                                    <span class="text-muted small">Selesai</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- ============================ PEMASOK ============================ --}}
        <div data-dss-section="dss-pemasok" class="d-none">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-primary text-white fw-bold">
                    <h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i>Tambah Pemasok Baru</h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.dss.suppliers.store') }}">
                        @csrf
                        <div class="lm-form-grid mb-3">
                            <div>
                                <label class="form-label" for="supplierName">Nama Pemasok</label>
                                <input type="text" class="form-control" id="supplierName" name="name" placeholder="Konveksi La Mamora"required>
                            </div>
                            <div>
                                <label class="form-label" for="supplierCode">Kode</label>
                                <input type="text" class="form-control" id="supplierCode" name="code" placeholder="SUP-006" required>
                            </div>
                            <div>
                                <label class="form-label" for="supplierContact">Narahubung</label>
                                <input type="text" class="form-control" id="supplierContact" name="contact_name" placeholder="Rudi Goalang" required>
                            </div>
                            <div>
                                <label class="form-label" for="supplierPhone">Telepon</label>
                                <input type="text" class="form-control" id="supplierPhone" name="phone" placeholder="0812-3456-7890" required>
                            </div>
                            <div>
                                <label class="form-label" for="supplierEmail">Email</label>
                                <input type="email" class="form-control" id="supplierEmail" name="email" placeholder="lamamora@gmail.com" required>
                            </div>
                            <div>
                                <label class="form-label" for="supplierCity">Kota</label>
                                <input type="text" class="form-control" id="supplierCity" name="city">
                            </div>
                            <div>
                                <label class="form-label" for="supplierLeadTime">Lead Time (hari)</label>
                                <input type="number" min="1" max="60" class="form-control" id="supplierLeadTime" name="lead_time_days" value="7" required>
                            </div>
                            <div>
                                <label class="form-label" for="supplierMoq">Minimum Order</label>
                                <input type="number" min="1" class="form-control" id="supplierMoq" name="min_order_qty" value="10" required>
                            </div>
                            <div>
                                <label class="form-label" for="supplierRating">Rating (0-5)</label>
                                <input type="number" step="0.1" min="0" max="5" class="form-control" id="supplierRating" name="rating" value="4">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-plus-lg me-1"></i>Tambah Pemasok
                        </button>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white fw-bold">
                    <h5 class="mb-0"><i class="bi bi-truck me-2"></i>Daftar Pemasok &amp; Relasi Produk</h5>
                </div>
                <div class="card-body">
                    @if(($suppliers ?? []) === [])
                        <x-ui.empty-state
                            icon="bi bi-truck"
                            title="Belum ada pemasok"
                            description="Tambahkan pemasok lewat form di atas."
                        />
                    @else
                        <div class="d-flex flex-column gap-3">
                            @foreach($supplierList as $supplier)
                                <details class="border rounded p-3 bg-white">
                                    <summary class="fw-bold">
                                        {{ $supplier->name }}
                                        <span class="lm-badge lm-badge-neutral ms-2">{{ $supplier->code }}</span>
                                        @if(! $supplier->is_active)
                                            <span class="lm-badge lm-badge-rejected ms-1">Nonaktif</span>
                                        @endif
                                    </summary>

                                    <div class="lm-table-wrap my-3">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <tbody>
                                                <tr>
                                                    <th class="text-start" style="width: 180px;">Kontak</th>
                                                    <td>
                                                        {{ $supplier->contact_name ?: '-' }}
                                                        &middot; {{ $supplier->phone ?: '-' }}
                                                        &middot; {{ $supplier->email ?: '-' }}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <th class="text-start">Lokasi</th>
                                                    <td>{{ $supplier->city ?: '-' }} {{ $supplier->address ? '('.$supplier->address.')' : '' }}</td>
                                                </tr>
                                                <tr>
                                                    <th class="text-start">Lead Time / MOQ</th>
                                                    <td>{{ $supplier->lead_time_days }} hari &middot; MOQ {{ $supplier->min_order_qty }} &middot; rating {{ number_format((float) $supplier->rating, 2) }}</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <form method="POST" action="{{ route('admin.dss.suppliers.update', $supplier->id) }}" class="mb-3">
                                        @csrf
                                        @method('PUT')
                                        <div class="lm-form-grid mb-2">
                                            <div>
                                                <label class="form-label">Nama</label>
                                                <input type="text" class="form-control" name="name" value="{{ $supplier->name }}" required>
                                            </div>
                                            <div>
                                                <label class="form-label">Kode</label>
                                                <input type="text" class="form-control" name="code" value="{{ $supplier->code }}" required>
                                            </div>
                                            <div>
                                                <label class="form-label">Narahubung</label>
                                                <input type="text" class="form-control" name="contact_name" value="{{ $supplier->contact_name }}">
                                            </div>
                                            <div>
                                                <label class="form-label">Telepon</label>
                                                <input type="text" class="form-control" name="phone" value="{{ $supplier->phone }}">
                                            </div>
                                            <div>
                                                <label class="form-label">Email</label>
                                                <input type="email" class="form-control" name="email" value="{{ $supplier->email }}">
                                            </div>
                                            <div>
                                                <label class="form-label">Kota</label>
                                                <input type="text" class="form-control" name="city" value="{{ $supplier->city }}">
                                            </div>
                                            <div>
                                                <label class="form-label">Lead Time</label>
                                                <input type="number" min="1" max="60" class="form-control" name="lead_time_days" value="{{ $supplier->lead_time_days }}" required>
                                            </div>
                                            <div>
                                                <label class="form-label">Minimum Order</label>
                                                <input type="number" min="1" class="form-control" name="min_order_qty" value="{{ $supplier->min_order_qty }}" required>
                                            </div>
                                            <div>
                                                <label class="form-label">Rating</label>
                                                <input type="number" step="0.1" min="0" max="5" class="form-control" name="rating" value="{{ $supplier->rating }}">
                                            </div>
                                        </div>
                                        <button type="submit" class="btn btn-sm btn-primary">
                                            <i class="bi bi-save me-1"></i>Simpan Perubahan
                                        </button>
                                    </form>

                                    <div class="d-flex flex-wrap gap-2">
                                        <form method="POST" action="{{ route('admin.dss.suppliers.toggle', $supplier->id) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">
                                                {{ $supplier->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.dss.suppliers.destroy', $supplier->id) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-trash me-1"></i>Hapus
                                            </button>
                                        </form>
                                    </div>

                                    <hr>

                                    <h6 class="fw-bold mb-2"><i class="bi bi-box me-1"></i>Relasi Produk (penawaran)</h6>
                                    @if($supplier->productSuppliers->isEmpty())
                                        <p class="text-muted small mb-2">Belum ada produk yang dilayani pemasok ini.</p>
                                    @else
                                        <div class="lm-table-wrap mb-2">
                                            <table class="table table-sm table-bordered align-middle mb-0">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Produk</th>
                                                        <th>Harga Beli</th>
                                                        <th>MOQ</th>
                                                        <th>Lead Time</th>
                                                        <th>Pilihan</th>
                                                        <th class="text-end">Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($supplier->productSuppliers as $offer)
                                                        <tr>
                                                            <td>{{ $offer->product?->name ?? '-' }}</td>
                                                            <td class="lm-score">Rp {{ number_format((float) $offer->price, 0, ',', '.') }}</td>
                                                            <td class="lm-score">{{ $offer->min_order_qty }}</td>
                                                            <td class="lm-score">{{ $offer->lead_time_days }} hari</td>
                                                            <td>
                                                                @if($offer->is_preferred)
                                                                    <span class="lm-badge lm-badge-approved">Utama</span>
                                                                @else
                                                                    <span class="lm-badge lm-badge-neutral">Cadangan</span>
                                                                @endif
                                                            </td>
                                                            <td class="text-end">
                                                                <form method="POST" action="{{ route('admin.dss.suppliers.offers.destroy', [$supplier->id, $offer->id]) }}">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                                        <i class="bi bi-x-lg"></i>
                                                                    </button>
                                                                </form>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif

                                    <form method="POST" action="{{ route('admin.dss.suppliers.offers.store', $supplier->id) }}" class="lm-form-grid">
                                        @csrf
                                        <div>
                                            <label class="form-label">Produk</label>
                                            <select class="form-select" name="product_id" required>
                                                <option value="">-- pilih produk --</option>
                                                @foreach($products as $product)
                                                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="form-label">Harga Beli</label>
                                            <input type="number" step="0.01" min="0" class="form-control" name="price" required>
                                        </div>
                                        <div>
                                            <label class="form-label">MOQ</label>
                                            <input type="number" min="1" class="form-control" name="min_order_qty" value="{{ $supplier->min_order_qty }}" required>
                                        </div>
                                        <div>
                                            <label class="form-label">Lead Time (hari)</label>
                                            <input type="number" min="1" max="60" class="form-control" name="lead_time_days" value="{{ $supplier->lead_time_days }}" required>
                                        </div>
                                        <div class="d-flex align-items-end">
                                            <div class="form-check mb-2">
                                                <input type="checkbox" class="form-check-input" name="is_preferred" value="1" id="preferred-{{ $supplier->id }}">
                                                <label class="form-check-label" for="preferred-{{ $supplier->id }}">Pemasok pilihan</label>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-end">
                                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-plus-lg me-1"></i>Tambah Penawaran
                                            </button>
                                        </div>
                                    </form>
                                </details>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- ============================ RIWAYAT ============================ --}}
        <div data-dss-section="dss-riwayat" class="d-none">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-primary text-white fw-bold">
                    <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>Riwayat Analisis (dss_runs)</h5>
                </div>
                <div class="card-body">
                    @if(isset($analyses) && $analyses->isEmpty())
                        <x-ui.empty-state
                            icon="bi bi-clock-history"
                            title="Belum ada riwayat analisis"
                            description='Klik "Jalankan & Simpan Analisis" untuk membuat run pertama.'
                        />
                    @elseif(isset($runs) && $runs->isEmpty())
                        <x-ui.empty-state
                            icon="bi bi-clock-history"
                            title="Belum ada riwayat analisis"
                            description='Klik "Jalankan & Simpan Analisis" untuk membuat run pertama.'
                        />
                    @else
                        <div class="lm-table-wrap">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 70px;">ID</th>
                                        <th>Nama</th>
                                        <th>Metode</th>
                                        <th>Status</th>
                                        <th>Kriteria</th>
                                        <th>Catatan</th>
                                        <th>Dibuat</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($runs as $run)
                                        <tr>
                                            <td class="lm-score">{{ $run->id }}</td>
                                            <td>{{ $run->name }}</td>
                                            <td>{{ $run->typeLabel() }}</td>
                                            <td>
                                                <span class="lm-badge {{ $run->status === 'completed' ? 'lm-badge-approved' : 'lm-badge-pending' }}">
                                                    {{ $run->status === 'completed' ? 'Selesai' : 'Draft' }}
                                                </span>
                                            </td>
                                            <td class="lm-score">{{ $run->criteria_count ?? '-' }}</td>
                                            <td>{{ \Illuminate\Support\Str::limit((string) ($run->notes ?? '-'), 60) }}</td>
                                            <td>{{ $run->created_at?->format('d/m/Y H:i') }}</td>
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
    @include('partials.dss-tabs-script', [
        'rootId' => 'adminDss',
        'defaultSection' => 'dss-ringkasan',
    ])
    <script>
        (function () {
            var form = document.getElementById('saw-weight-form');
            if (!form) { return; }
            var inputs = form.querySelectorAll('.saw-weight-input');
            var totalEl = document.getElementById('saw-weight-total');
            var statusEl = document.getElementById('saw-weight-status');
            var submit = document.getElementById('saw-weight-submit');

            function recalc() {
                var total = 0;
                inputs.forEach(function (input) {
                    var value = parseFloat(input.value);
                    if (!isNaN(value)) { total += value; }
                });
                var rounded = Math.round(total * 100) / 100;
                if (totalEl) { totalEl.textContent = rounded.toFixed(2); }
                var ok = Math.abs(total - 100) <= 0.01;
                if (statusEl) {
                    statusEl.textContent = ok ? 'Valid' : 'Harus 100%';
                    statusEl.className = 'ms-2 small ' + (ok ? 'text-success' : 'text-danger');
                }
                if (submit) { submit.disabled = !ok; }
            }

            inputs.forEach(function (input) {
                input.addEventListener('input', recalc);
                input.addEventListener('change', recalc);
            });
            recalc();
        })();
    </script>
@endpush
