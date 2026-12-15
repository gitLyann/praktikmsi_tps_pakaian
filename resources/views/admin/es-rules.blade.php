@extends('layouts.app', [
    'title' => $title ?? 'Aturan Pakar (ES)',
    'sidebar' => true,
    'activeRoute' => $activeRoute ?? 'admin.es.rules.index',
    'dashboardRoute' => $dashboardRoute ?? 'admin.dashboard',
])

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <p class="text-uppercase text-muted small mb-1 fw-semibold">5 · ES - Sistem Pakar</p>
            <h2 class="h3 mb-1">Aturan Pakar & Riwayat Konsultasi</h2>
            <p class="text-muted mb-0">Pantau aturan rekomendasi gaya dan lihat ringkasan konsultasi pelanggan. Halaman ini read-only untuk data aturan, kecuali aktivasi aturan.</p>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">Total Konsultasi</div><div class="fs-3 fw-bold">{{ $summary['total'] }}</div></div></div></div>
        <div class="col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">Rata-rata Confidence</div><div class="fs-3 fw-bold">{{ $summary['avg_confidence'] }}%</div></div></div></div>
        <div class="col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">Fallback (belum yakin)</div><div class="fs-3 fw-bold">{{ $summary['fallback'] }}</div></div></div></div>
        <div class="col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small">Aturan Aktif</div><div class="fs-3 fw-bold">{{ $summary['active_rules'] }} / {{ $rules->count() }}</div></div></div></div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3"><h3 class="h6 mb-0">Daftar Aturan Pakar</h3></div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Aturan</th>
                        <th>Kondisi</th>
                        <th>Kesimpulan</th>
                        <th>CF</th>
                        <th>Prioritas</th>
                        <th>Status</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rules as $rule)
                        <tr>
                            <td class="fw-semibold">{{ $rule->name }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach((array) $rule->conditions as $k => $v)
                                        <span class="badge text-bg-light border">{{ $k }}: {{ $v }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td>
                                <div class="small">
                                    <div><span class="text-muted">Gaya:</span> {{ $rule->conclusion['style'] ?? '-' }}</div>
                                    <div><span class="text-muted">Kategori:</span> {{ implode(', ', (array) ($rule->conclusion['categories'] ?? [])) ?: '-' }}</div>
                                </div>
                            </td>
                            <td>{{ number_format((float) $rule->cf, 2, ',', '.') }}</td>
                            <td>{{ $rule->priority }}</td>
                            <td>
                                @if($rule->is_active)
                                    <span class="badge text-bg-success">Aktif</span>
                                @else
                                    <span class="badge text-bg-secondary">Nonaktif</span>
                                @endif
                            </td>
                            <td class="text-end">
                                <form action="{{ route('admin.es.rules.toggle', $rule) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm {{ $rule->is_active ? 'btn-outline-secondary' : 'btn-outline-success' }}">
                                        {{ $rule->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">Belum ada aturan pakar. Jalankan seeder ExpertSystemSeeder.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h3 class="h6 mb-0">Riwayat Konsultasi Terbaru</h3>
            <span class="text-muted small">20 data terakhir</span>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Waktu</th>
                        <th>Pengguna</th>
                        <th>Jawaban</th>
                        <th>Hasil</th>
                        <th>Confidence</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($consultations as $item)
                        <tr>
                            <td class="small text-muted">{{ $item->created_at?->format('d M Y H:i') }}</td>
                            <td>{{ $item->user?->name ?? 'Tamu' }}</td>
                            <td class="small">
                                @foreach((array) $item->answers as $k => $v)
                                    <span class="badge text-bg-light border me-1 mb-1">{{ $k }}: {{ $v }}</span>
                                @endforeach
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ data_get($item->result, 'conclusion.style', '-') }}</div>
                                <div class="text-muted">{{ implode(', ', (array) data_get($item->result, 'conclusion.categories', [])) }}</div>
                            </td>
                            <td>
                                @if($item->is_fallback)
                                    <span class="badge text-bg-warning">Fallback</span>
                                @else
                                    <span class="badge text-bg-primary">{{ $item->confidence }}%</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada riwayat konsultasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
