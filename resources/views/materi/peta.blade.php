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
</div>
@endsection
