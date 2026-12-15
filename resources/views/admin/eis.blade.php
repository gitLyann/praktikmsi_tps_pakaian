@extends('layouts.app', [
    'title' => 'EIS Kinerja Staf',
    'sidebar' => true,
    'activeRoute' => 'eis',
    'dashboardRoute' => 'admin.dashboard',
])

@section('content')
<div id="eisDashboard">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-1"><i class="bi bi-person-badge me-2"></i>EIS Kinerja Staf</h3>
            <p class="text-muted mb-0 small">Integrasi TPS, OAS, dan DSS. Penjualan hanya transaksi <strong>completed</strong>. Peringkat dihitung dengan metode <strong>SAW</strong>.</p>
            <p class="text-muted mb-0 small">
                Data terakhir disinkronkan:
                <strong>{{ $lastSyncedAt ? \Carbon\Carbon::parse($lastSyncedAt)->format('d/m/Y H:i') : 'belum pernah' }}</strong>
            </p>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <form method="GET" action="{{ route('admin.eis') }}" class="d-flex gap-2 align-items-center">
                <label for="eisPeriod" class="small text-muted mb-0">Periode</label>
                <select name="period" id="eisPeriod" class="form-select form-select-sm" style="width: auto">
                    @foreach($periods as $option)
                        <option value="{{ $option }}" @selected($option === $period)>{{ $option }}</option>
                    @endforeach
                </select>
                <button class="btn btn-sm btn-primary">Terapkan</button>
            </form>
            <form method="POST" action="{{ route('admin.eis.sync') }}">
                @csrf
                <button class="btn btn-sm btn-outline-primary" type="submit">
                    <i class="bi bi-arrow-repeat me-1"></i>Sinkronkan Sekarang
                </button>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <x-ui.stat-card label="Staf Aktif" :value="$overview['active_staff']" icon="bi bi-people" tone="primary" />
        <x-ui.stat-card label="Rata-rata Capaian Target" :value="$overview['avg_target_achievement'] !== null ? number_format((float) $overview['avg_target_achievement'], 2).'%' : '-'" :note="$overview['avg_target_achievement'] === null ? 'Belum ada target periode ini' : null" icon="bi bi-bullseye" tone="success" />
        <x-ui.stat-card label="Staf Terbaik" :value="$overview['best_staff']['name'] ?? '-'" :note="($overview['best_staff']['score'] ?? null) !== null ? 'Skor V '.number_format((float) $overview['best_staff']['score'], 4) : null" icon="bi bi-trophy" tone="warning" />
        <x-ui.stat-card label="Exception Terbuka" :value="$overview['open_exceptions']" icon="bi bi-exclamation-triangle" tone="danger" />
    </div>
    <div class="row g-3 mb-3">
        <x-ui.stat-card label="Transaksi Menunggu Konfirmasi" :value="$overview['pending_transactions'] ?? 0" :note="(($overview['pending_stale_transactions'] ?? 0) > 0) ? (($overview['pending_stale_transactions'] ?? 0).' transaksi > 24 jam') : 'Semua masih dalam batas 24 jam'" icon="bi bi-hourglass-split" tone="warning" />
        <x-ui.stat-card label="Transaksi Dibatalkan (Periode)" :value="$overview['cancelled_transactions'] ?? 0" icon="bi bi-x-circle" tone="danger" />
    </div>

    @if(! $hasEisData)
        <div class="alert alert-warning d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <div>
                <strong>Database EIS belum berisi data.</strong>
                <span class="small">Jalankan sinkronisasi agar dimensi staf dan fakta harian terisi.</span>
            </div>
            <form method="POST" action="{{ route('admin.eis.sync') }}" class="mb-0">
                @csrf
                <button class="btn btn-sm btn-primary" type="submit">Sinkronkan Sekarang</button>
            </form>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-8">
            <x-ui.card title="Tren Penjualan per Staf" icon="bi bi-graph-up">
                <div class="small text-muted mb-2">Omzet harian transaksi completed pada periode {{ $period }}.</div>
                <canvas id="eisTrend" height="110"></canvas>
            </x-ui.card>
        </div>
        <div class="col-12 col-lg-4">
            <x-ui.card title="Komposisi Aktivitas" icon="bi bi-pie-chart">
                <canvas id="eisActivity" height="160"></canvas>
            </x-ui.card>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-8">
            <x-ui.card title="Ranking Kinerja (SAW)" icon="bi bi-list-ol" flush>
                <div class="px-3 pt-3 small text-muted">Skor preferensi <strong>V</strong> (SAW) = jumlah bobot x nilai ternormalisasi. Nilai V lebih besar = peringkat lebih baik.</div>
                <x-ui.table label="Ranking kinerja staf">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>#</th><th>Staf</th><th>Profil</th><th>Omzet</th><th>Trx</th><th>Approval</th><th>Respons</th><th>Capaian</th><th>V (SAW)</th><th>Status</th><th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($ranking as $row)
                                <tr>
                                    <td><strong>{{ $row->rank ?? '-' }}</strong></td>
                                    <td>{{ $row->employee?->name ?? '-' }}</td>
                                    <td>{{ $row->employee?->position ?? '-' }}</td>
                                    <td>Rp {{ number_format((float) $row->total_sales, 0, ',', '.') }}</td>
                                    <td>{{ $row->transactions_count }}</td>
                                    <td>{{ $row->restock_submitted > 0 ? number_format($row->restock_approved / $row->restock_submitted * 100, 1).'%' : '-' }}</td>
                                    <td>{{ $row->restock_submitted > 0 || (float) $row->avg_response_hours > 0 ? number_format((float) $row->avg_response_hours, 1).' jam' : '-' }}</td>
                                    <td>{{ ($row->has_target ?? false) ? number_format((float) $row->target_achievement, 1).'%' : '-' }}</td>
                                    <td>{{ $row->performance_score !== null ? number_format((float) $row->performance_score, 4) : '-' }}</td>
                                    <td>
                                        <span class="badge bg-{{ $row->status === 'green' ? 'success' : ($row->status === 'yellow' ? 'warning' : 'danger') }}">
                                            {{ ucfirst($row->status) }}
                                        </span>
                                    </td>
                                    <td><a href="{{ route('admin.eis.detail', $row->employee_id) }}" class="btn btn-sm btn-outline-primary">Detail</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="11"><x-ui.empty-state title="Belum ada snapshot" description="Klik Sinkronkan Sekarang atau jalankan php artisan eis:snapshot setelah data tersedia." /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </x-ui.table>
            </x-ui.card>
        </div>
        <div class="col-12 col-xl-4">
            <x-ui.card title="Exception Terbuka" icon="bi bi-exclamation-diamond" flush>
                <x-ui.table label="Daftar exception EIS">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Staf</th><th>Jenis</th><th>Pesan</th><th></th></tr></thead>
                        <tbody>
                            @forelse($exceptions->whereNull('resolved_at') as $item)
                                <tr>
                                    <td>{{ $item->employee?->name ?? '-' }}</td>
                                    <td><span class="badge bg-{{ $item->severity === 'danger' ? 'danger' : ($item->severity === 'warning' ? 'warning' : 'info') }}">{{ $item->type }}</span></td>
                                    <td class="small">{{ $item->message }}</td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.eis.exception.resolve', $item) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-secondary">Selesai</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4"><x-ui.empty-state icon="bi bi-check2-circle" title="Tidak ada exception" description="Semua indikator dalam batas normal." /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </x-ui.table>
            </x-ui.card>
        </div>
    </div>

    <x-ui.card title="Bobot Kriteria SAW" icon="bi bi-sliders" class="mb-3">
        <p class="small text-muted mb-3">Atur bobot langsung (persen) per kriteria. Total wajib <strong>100%</strong>. Kriteria <span class="badge bg-success">benefit</span> makin besar makin baik; <span class="badge bg-warning text-dark">cost</span> makin kecil makin baik (contoh: waktu respons).</p>
        <form method="POST" action="{{ route('admin.eis.weights.store') }}" id="eisWeightForm">
            @csrf
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-2">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Kriteria</th>
                            <th>Tipe</th>
                            <th style="width: 180px;">Bobot (%)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($criteria['criteria'] as $index => $criterion)
                            <tr>
                                <td><code>{{ $criterion->code }}</code></td>
                                <td>{{ $criterion->name }}</td>
                                <td>
                                    <input type="hidden" name="weights[{{ $index }}][criterion_id]" value="{{ $criterion->id }}">
                                    <select name="weights[{{ $index }}][type]" class="form-select form-select-sm" style="max-width: 140px;">
                                        <option value="benefit" @selected(old('weights.'.$index.'.type', $criterion->type) === 'benefit')>Benefit</option>
                                        <option value="cost" @selected(old('weights.'.$index.'.type', $criterion->type) === 'cost')>Cost</option>
                                    </select>
                                </td>
                                <td>
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="0.01" min="0" max="100" name="weights[{{ $index }}][weight_percent]" value="{{ old('weights.'.$index.'.weight_percent', round((float) $criterion->weight * 100, 2)) }}" class="form-control eis-weight-input" required>
                                        <span class="input-group-text">%</span>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><x-ui.empty-state title="Kriteria belum tersedia" description="Jalankan sinkronisasi atau seed kriteria EIS." /></td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3" class="text-end">Total</th>
                            <th>
                                <span id="eisWeightTotal" class="fw-semibold">{{ number_format((float) ($criteria['total_percent'] ?? 0), 2) }}%</span>
                                <span id="eisWeightStatus" class="small ms-1"></span>
                            </th>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @error('weights')
                <div class="text-danger small mb-2">{{ $message }}</div>
            @enderror
            <button class="btn btn-sm btn-primary" type="submit" id="eisWeightSubmit">Simpan Bobot</button>
        </form>
    </x-ui.card>

    <x-ui.card title="Langkah Perhitungan SAW" icon="bi bi-calculator">
        <p class="text-muted small mb-3">Rumus SAW: normalisasi benefit <code>r_ij = x_ij / max(x_ij)</code>, cost <code>r_ij = min(x_ij) / x_ij</code>, skor preferensi <code>V_i = &Sigma; (w_j x r_ij)</code>. Nilai V terbesar = peringkat 1.</p>

        @if(empty($sawDetails['rows']) || empty($sawDetails['criteria']))
            <div class="text-muted small">Belum ada data perhitungan SAW untuk periode ini.</div>
        @else
            <h6 class="fw-bold mb-2">1. Matriks Keputusan (X)</h6>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Staf</th>
                            @foreach($sawDetails['criteria'] as $c)
                                <th>{{ $c['code'] }} <span class="text-muted fw-normal">({{ $c['type'] }})</span></th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sawDetails['rows'] as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td>
                                @foreach($sawDetails['criteria'] as $c)
                                    <td>{{ number_format((float) ($row['matrix'][$c['id']] ?? 0), 2) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <h6 class="fw-bold mb-2">2. Normalisasi Matriks (R)</h6>
            <div class="table-responsive mb-3">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Staf</th>
                            @foreach($sawDetails['criteria'] as $c)
                                <th>{{ $c['code'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sawDetails['rows'] as $row)
                            <tr>
                                <td>{{ $row['name'] }}</td>
                                @foreach($sawDetails['criteria'] as $c)
                                    <td>{{ number_format((float) ($row['normalized'][$c['id']] ?? 0), 4) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <h6 class="fw-bold mb-2">3. Nilai Terbobot (w x r) dan Skor V</h6>
            <div class="table-responsive mb-0">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Staf</th>
                            @foreach($sawDetails['criteria'] as $c)
                                <th>{{ $c['code'] }} <span class="text-muted fw-normal">({{ number_format((float) $c['weight_percent'], 2) }}%)</span></th>
                            @endforeach
                            <th>V (Skor)</th>
                            <th>Rank</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sawDetails['rows'] as $row)
                            <tr @class(['table-success' => ($row['rank'] ?? null) === 1])>
                                <td>{{ $row['name'] }}</td>
                                @foreach($sawDetails['criteria'] as $c)
                                    <td>{{ number_format((float) ($row['weighted'][$c['id']] ?? 0), 4) }}</td>
                                @endforeach
                                <td class="fw-semibold">{{ $row['score'] !== null ? number_format((float) $row['score'], 4) : '-' }}</td>
                                <td>{{ $row['rank'] ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function () {
  const trend = @json($trend);
  const activity = @json($activityMix);
  if (typeof Chart === 'undefined') return;
  const token = (name, fallback) => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;
  const palette = [
    token('--lm-chart-1', '#2563eb'), token('--lm-chart-2', '#16a34a'),
    token('--lm-chart-3', '#f59e0b'), token('--lm-chart-4', '#ef4444'),
    token('--lm-chart-5', '#8b5cf6'),
  ];
  Chart.defaults.color = token('--lm-muted', '#64748b');
  Chart.defaults.borderColor = token('--lm-border', '#e2e8f0');
  const trendCanvas = document.getElementById('eisTrend');
  if (trendCanvas) {
    new Chart(trendCanvas, {
      type: 'line',
      data: {
        labels: trend.labels,
        datasets: (trend.datasets || []).map((set, index) => ({
          label: set.name,
          data: set.data,
          borderColor: palette[index % palette.length],
          backgroundColor: palette[index % palette.length],
          fill: false,
          tension: 0.25,
          borderWidth: 2,
        })),
      },
      options: { responsive: true, interaction: { mode: 'index', intersect: false } }
    });
  }
  const activityCanvas = document.getElementById('eisActivity');
  if (activityCanvas) {
    new Chart(activityCanvas, {
      type: 'doughnut',
      data: {
        labels: activity.labels,
        datasets: [{ data: activity.data, backgroundColor: palette, borderWidth: 1 }],
      },
      options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
    });
  }

  // Validasi live total bobot SAW = 100%
  const weightInputs = Array.from(document.querySelectorAll('.eis-weight-input'));
  const totalEl = document.getElementById('eisWeightTotal');
  const statusEl = document.getElementById('eisWeightStatus');
  const submitBtn = document.getElementById('eisWeightSubmit');
  function updateWeightTotal() {
    if (!totalEl) return;
    const total = weightInputs.reduce((sum, input) => sum + (parseFloat(input.value) || 0), 0);
    const rounded = Math.round(total * 100) / 100;
    totalEl.textContent = rounded.toFixed(2) + '%';
    const ok = Math.abs(total - 100) < 0.01;
    totalEl.className = 'fw-semibold ' + (ok ? 'text-success' : 'text-danger');
    if (statusEl) statusEl.textContent = ok ? '(valid)' : '(harus 100%)';
    if (submitBtn) submitBtn.disabled = !ok;
  }
  weightInputs.forEach((input) => input.addEventListener('input', updateWeightTotal));
  updateWeightTotal();
})();
</script>
@endpush
