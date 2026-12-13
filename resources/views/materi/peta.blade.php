@extends('layouts.app', [
    'title' => 'Peta Materi',
    'sidebar' => true,
    'activeRoute' => 'materi.peta',
    'dashboardRoute' => auth()->user()?->role === 'admin' ? 'admin.dashboard' : 'staff.dashboard',
    'topbarEyebrow' => 'Peta Materi Sistem',
])

@section('content')
<div class="d-flex flex-column gap-4">
    <div class="card shadow-sm border-0">
        <div class="card-body">
            <h4 class="mb-2">Peta Materi Praktikum MSI</h4>
            <p class="text-muted mb-0">
                Halaman ini memetakan urutan materi TPS, OAS, MIS, DSS, ES, EIS, dan KMS ke menu yang tersedia di aplikasi La Mamora.
                Setiap kartu menampilkan fungsi materi, menu terkait, status implementasi, dan peran pengguna.
            </p>
        </div>
    </div>

    <div class="row g-3">
        @foreach($materi as $item)
            @php
                $status = $item['status'] ?? 'Dalam pengembangan';
                $badgeClass = $status === 'Lengkap' ? 'bg-success' : 'bg-warning text-dark';
            @endphp
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="text-muted small fw-semibold">{{ $item['nomor'] }} - {{ $item['kode'] }}</div>
                                <h5 class="mb-1">{{ $item['nama'] }}</h5>
                                <div class="small text-muted">{{ $item['singkat'] }}</div>
                            </div>
                            <span class="badge {{ $badgeClass }}">{{ $status }}</span>
                        </div>

                        <p class="small text-muted mb-3">{{ $item['deskripsi'] }}</p>

                        <div class="mb-3">
                            <div class="small fw-semibold mb-2">Menu terkait</div>
                            <ul class="mb-0 ps-3 small">
                                @forelse($item['menu'] as $menu)
                                    @php
                                        $url = null;
                                        if (!empty($menu['route'])) {
                                            $params = $menu['params'] ?? [];
                                            $url = route($menu['route'], $params);
                                            if (!empty($menu['fragment'])) {
                                                $url .= '#' . $menu['fragment'];
                                            }
                                        } elseif (!empty($menu['url'])) {
                                            $url = $menu['url'];
                                        }
                                    @endphp
                                    <li class="mb-1">
                                        @if($url)
                                            <a href="{{ $url }}" class="text-decoration-none">{{ $menu['label'] }}</a>
                                        @else
                                            <span class="text-muted">{{ $menu['label'] }}</span>
                                            @if(!empty($menu['badge']))
                                                <span class="badge bg-secondary ms-1">{{ $menu['badge'] }}</span>
                                            @endif
                                        @endif
                                    </li>
                                @empty
                                    <li class="text-muted">Belum ada menu untuk peran ini.</li>
                                @endforelse
                            </ul>
                        </div>

                        <div class="mt-auto pt-2 border-top small text-muted">
                            <span class="fw-semibold text-dark">Peran:</span>
                            {{ collect($item['peran'] ?? [])->map(fn ($role) => ucfirst($role))->implode(', ') }}
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header">
            <h5 class="lm-section-title mb-0"><i class="bi bi-arrow-repeat me-2"></i>Siklus Pengetahuan KMS</h5>
        </div>
        <div class="card-body">
            <p class="text-muted">
                KMS bukan sekadar tempat FAQ. Pengetahuan operasional berputar melalui tiga tahap agar
                tetap relevan dengan praktik di toko.
            </p>
            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <div class="border rounded-3 h-100 p-3">
                        <div class="text-muted small fw-semibold mb-1">1 · Eksternalisasi</div>
                        <h6 class="fw-bold">Manager menulis pengetahuan</h6>
                        <p class="small text-muted mb-0">
                            Pengetahuan tacit dari pengalaman operasional dituangkan menjadi SOP, panduan,
                            aturan, dan FAQ yang tersimpan di KMS.
                        </p>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="border rounded-3 h-100 p-3">
                        <div class="text-muted small fw-semibold mb-1">2 · Internalisasi</div>
                        <h6 class="fw-bold">Staf membaca dan menerapkan</h6>
                        <p class="small text-muted mb-0">
                            Staf membuka Pusat Pengetahuan, menandai artikel yang sudah dibaca, lalu
                            menerapkan langkahnya pada transaksi dan pengajuan restock.
                        </p>
                    </div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="border rounded-3 h-100 p-3">
                        <div class="text-muted small fw-semibold mb-1">3 · Pembaruan</div>
                        <h6 class="fw-bold">Usulan staf menjadi revisi</h6>
                        <p class="small text-muted mb-0">
                            Staf mengirim masukan dari halaman artikel. Manager meninjau, menerima atau
                            menolak dengan catatan, lalu memperbarui SOP agar siklus berulang.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
