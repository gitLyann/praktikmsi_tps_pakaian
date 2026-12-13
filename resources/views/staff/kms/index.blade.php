@extends('layouts.app', [
    'title' => 'Pusat Pengetahuan',
    'sidebar' => true,
    'activeRoute' => 'staff.kms.index',
    'dashboardRoute' => auth()->user()?->role === 'admin' ? 'admin.dashboard' : 'staff.dashboard',
    'topbarEyebrow' => '7 · KMS',
])

@section('content')
    @php
        $badgeType = [
            'sop' => 'bg-primary bg-opacity-10 text-primary',
            'panduan' => 'bg-info bg-opacity-10 text-info',
            'aturan' => 'bg-warning bg-opacity-10 text-warning',
            'faq' => 'bg-secondary bg-opacity-10 text-secondary',
        ];
    @endphp

    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
        <div>
            <h3 class="mb-1">Pusat Pengetahuan</h3>
            <p class="text-muted mb-0">
                Baca SOP, panduan, aturan, dan FAQ operasional. Tandai artikel yang sudah dibaca dan kirim
                masukan bila ada langkah yang perlu diperbarui.
            </p>
        </div>
        <span class="badge bg-primary bg-opacity-10 text-primary">
            <i class="bi bi-person-circle me-1"></i>{{ Auth::user()->role_label }}
        </span>
    </div>

    @if(session('success'))
        <x-ui.toast type="success" class="mb-3">{{ session('success') }}</x-ui.toast>
    @endif

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="lm-section-title mb-0"><i class="bi bi-search me-2"></i>Cari Pengetahuan</h5>
            <a href="{{ route('staff.kms.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
            </a>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('staff.kms.index') }}" class="row g-3 align-items-end">
                <div class="col-12 col-lg-5">
                    <label class="form-label" for="staffKmsSearch">Kata Kunci</label>
                    <input type="search" class="form-control" id="staffKmsSearch" name="q"
                        value="{{ $search }}" placeholder="Cari judul, ringkasan, atau isi artikel">
                </div>
                <div class="col-6 col-lg-2">
                    <label class="form-label" for="staffKmsType">Jenis</label>
                    <select class="form-select" id="staffKmsType" name="type">
                        <option value="all">Semua</option>
                        @foreach(\App\Models\KnowledgeArticle::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-lg-3">
                    <label class="form-label" for="staffKmsKategori">Kategori</label>
                    <select class="form-select" id="staffKmsKategori" name="kategori">
                        <option value="0">Semua</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-lg-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-funnel me-1"></i>Terapkan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        @forelse($articles as $article)
            @php
                $isRead = (bool) $article->is_read;
            @endphp
            <div class="col-12 col-lg-6">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div class="d-flex gap-2 flex-wrap">
                                <span class="badge {{ $badgeType[$article->type] ?? 'bg-secondary' }}">{{ $article->typeLabel() }}</span>
                                <span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $article->category?->name ?? 'Umum' }}</span>
                            </div>
                            @if($isRead)
                                <span class="badge bg-success"><i class="bi bi-check2 me-1"></i>Sudah dibaca</span>
                            @else
                                <span class="badge bg-warning text-dark"><i class="bi bi-book me-1"></i>Belum dibaca</span>
                            @endif
                        </div>

                        <h5 class="mb-2">
                            <a href="{{ route('staff.kms.show', $article) }}" class="text-decoration-none">
                                {{ $article->title }}
                            </a>
                        </h5>
                        <p class="text-muted small flex-grow-1 mb-3">{{ $article->excerpt(180) }}</p>

                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small text-muted">
                                {{ $article->published_at?->format('d M Y') ?? 'Belum terbit' }}
                            </span>
                            <a href="{{ route('staff.kms.show', $article) }}" class="btn btn-sm btn-outline-primary">
                                Baca <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <x-ui.empty-state icon="bi-journal-x" title="Belum ada artikel pengetahuan"
                    description="Artikel yang diterbitkan Manager akan tampil di sini." />
            </div>
        @endforelse
    </div>

    <div class="mt-3">
        {{ $articles->links() }}
    </div>
@endsection
