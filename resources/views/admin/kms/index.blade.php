@extends('layouts.app', [
    'title' => 'Kelola Pengetahuan (KMS)',
    'sidebar' => true,
    'activeRoute' => 'admin.kms',
    'dashboardRoute' => 'admin.dashboard',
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
            <h3 class="mb-1">Pusat Pengetahuan (KMS)</h3>
            <p class="text-muted mb-0">
                Tulis SOP, panduan, aturan, dan FAQ; terbitkan untuk staf atau pelanggan;
                lalu tinjau usulan staf sebagai bahan pembaruan pengetahuan.
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('admin.kms.feedback') }}" class="btn btn-outline-primary">
                <i class="bi bi-chat-left-text me-1"></i>Tinjau Masukan
                @if($summary['new_feedback'] > 0)
                    <span class="badge bg-danger ms-1">{{ $summary['new_feedback'] }}</span>
                @endif
            </a>
            <a href="{{ route('admin.kms.articles.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-circle me-1"></i>Tulis Artikel
            </a>
        </div>
    </div>

    @if(session('success'))
        <x-ui.toast type="success" class="mb-3">{{ session('success') }}</x-ui.toast>
    @endif

    @if(session('error'))
        <x-ui.toast type="danger" class="mb-3">{{ session('error') }}</x-ui.toast>
    @endif

    @if($errors->any())
        <x-ui.toast type="danger" class="mb-3">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $errorMessage)
                    <li>{{ $errorMessage }}</li>
                @endforeach
            </ul>
        </x-ui.toast>
    @endif

    <div class="lm-metric-row mb-4">
        <div class="lm-metric">
            <div class="lm-metric-label">Artikel Terbit</div>
            <div class="lm-metric-value is-success">{{ $summary['published'] }}</div>
        </div>
        <div class="lm-metric">
            <div class="lm-metric-label">Draft</div>
            <div class="lm-metric-value">{{ $summary['draft'] }}</div>
        </div>
        <div class="lm-metric">
            <div class="lm-metric-label">Masukan Baru</div>
            <div class="lm-metric-value {{ $summary['new_feedback'] > 0 ? 'is-danger' : '' }}">{{ $summary['new_feedback'] }}</div>
        </div>
        <div class="lm-metric">
            <div class="lm-metric-label">Staf Membaca SOP</div>
            <div class="lm-metric-value">{{ $summary['read_rate'] }}%</div>
            <div class="small text-muted">{{ $summary['staff'] }} staf aktif</div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="lm-section-title mb-0"><i class="bi bi-search me-2"></i>Cari &amp; Filter Artikel</h5>
            <a href="{{ route('admin.kms') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
            </a>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('admin.kms') }}" class="row g-3 align-items-end">
                <div class="col-12 col-lg-4">
                    <label class="form-label" for="kmsSearch">Kata Kunci</label>
                    <input type="search" class="form-control" id="kmsSearch" name="q"
                        value="{{ $search }}" placeholder="Cari judul, ringkasan, atau isi artikel">
                </div>
                <div class="col-6 col-lg-2">
                    <label class="form-label" for="kmsStatus">Status</label>
                    <select class="form-select" id="kmsStatus" name="status">
                        <option value="all">Semua</option>
                        @foreach(\App\Models\KnowledgeArticle::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label class="form-label" for="kmsType">Jenis</label>
                    <select class="form-select" id="kmsType" name="type">
                        <option value="all">Semua</option>
                        @foreach(\App\Models\KnowledgeArticle::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <label class="form-label" for="kmsKategori">Kategori</label>
                    <select class="form-select" id="kmsKategori" name="kategori">
                        <option value="0">Semua</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-lg-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-funnel me-1"></i>Terapkan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="lm-section-title mb-0"><i class="bi bi-journal-text me-2"></i>Daftar Artikel</h5>
            <span class="badge bg-primary bg-opacity-10 text-primary">{{ $articles->total() }} artikel</span>
        </div>
        <div class="card-body">
            <x-ui.table label="Daftar artikel pengetahuan">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Judul</th>
                            <th>Kategori</th>
                            <th>Status</th>
                            <th class="text-center">Dibaca Staf</th>
                            <th class="text-center">Masukan</th>
                            <th>Diperbarui</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($articles as $article)
                            @php
                                $readPercent = \App\Models\KnowledgeArticle::readPercent($staffCount, (int) $article->staff_reads_count);
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('admin.kms.articles.show', $article) }}" class="fw-semibold text-decoration-none">
                                        {{ $article->title }}
                                    </a>
                                    <div class="small text-muted">
                                        <span class="badge {{ $badgeType[$article->type] ?? 'bg-secondary' }}">{{ $article->typeLabel() }}</span>
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $article->visibilityLabel() }}</span>
                                        @if($article->related_feature)
                                            <span class="small text-muted">· {{ $article->relatedFeatureLabel() }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="small">{{ $article->category?->name ?? '-' }}</td>
                                <td>
                                    <span class="badge {{ $article->status === 'published' ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $article->statusLabel() }}
                                    </span>
                                </td>
                                <td class="text-center">
                                    @if($article->status === 'published')
                                        <div class="fw-semibold">{{ $readPercent }}%</div>
                                        <div class="small text-muted">{{ $article->staff_reads_count }}/{{ $staffCount }} staf</div>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($article->pending_feedback_count > 0)
                                        <span class="badge bg-danger">{{ $article->pending_feedback_count }}</span>
                                    @else
                                        <span class="text-muted">0</span>
                                    @endif
                                </td>
                                <td class="small text-muted">{{ $article->updated_at?->format('d M Y') }}</td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-1 flex-wrap">
                                        <a href="{{ route('admin.kms.articles.edit', $article) }}" class="btn btn-sm btn-outline-primary" title="Ubah">
                                            <i class="bi bi-pencil-square"></i>
                                        </a>
                                        @if($article->status === 'published')
                                            <form method="POST" action="{{ route('admin.kms.articles.draft', $article) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-warning" title="Tarik ke draft">
                                                    <i class="bi bi-arrow-down-circle"></i>
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.kms.articles.publish', $article) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Terbitkan">
                                                    <i class="bi bi-send-check"></i>
                                                </button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.kms.articles.destroy', $article) }}"
                                            onsubmit="return confirm('Hapus artikel ini beserta riwayat baca dan masukannya?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">
                                    Belum ada artikel pada filter ini.
                                    <a href="{{ route('admin.kms.articles.create') }}">Tulis artikel pertama</a>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table>

            <div class="mt-3">
                {{ $articles->links() }}
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="lm-section-title mb-0"><i class="bi bi-tags me-2"></i>Kategori Pengetahuan</h5>
            <span class="small text-muted">Kategori yang masih dipakai artikel tidak dapat dihapus.</span>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.kms.categories.store') }}" class="row g-2 align-items-end mb-4">
                @csrf
                <div class="col-12 col-lg-4">
                    <label class="form-label" for="kategoriNama">Nama Kategori Baru</label>
                    <input type="text" class="form-control" id="kategoriNama" name="name" required maxlength="100"
                        value="{{ old('name') }}" placeholder="Contoh: Operasional Stok">
                </div>
                <div class="col-12 col-lg-4">
                    <label class="form-label" for="kategoriDeskripsi">Deskripsi</label>
                    <input type="text" class="form-control" id="kategoriDeskripsi" name="description" maxlength="255"
                        value="{{ old('description') }}" placeholder="Ringkasan isi kategori (opsional)">
                </div>
                <div class="col-4 col-lg-2">
                    <label class="form-label" for="kategoriUrutan">Urutan</label>
                    <input type="number" class="form-control" id="kategoriUrutan" name="sort_order" min="0" max="999" value="{{ old('sort_order', 0) }}">
                </div>
                <div class="col-8 col-lg-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-circle me-1"></i>Tambah
                    </button>
                </div>
            </form>

            @forelse($categories as $category)
                <div class="border rounded-3 p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                        <div>
                            <div class="fw-semibold">{{ $category->name }}</div>
                            <div class="small text-muted">
                                {{ $category->description ?: 'Tanpa deskripsi' }}
                                · {{ $category->articles_count }} artikel ({{ $category->published_articles_count }} terbit)
                            </div>
                        </div>
                        <form method="POST" action="{{ route('admin.kms.categories.destroy', $category) }}"
                            onsubmit="return confirm('Hapus kategori ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger" @disabled($category->articles_count > 0)>
                                <i class="bi bi-trash me-1"></i>Hapus
                            </button>
                        </form>
                    </div>
                    <form method="POST" action="{{ route('admin.kms.categories.update', $category) }}" class="row g-2 align-items-end">
                        @csrf
                        @method('PUT')
                        <div class="col-12 col-lg-4">
                            <label class="form-label small" for="kategoriNama{{ $category->id }}">Nama</label>
                            <input type="text" class="form-control form-control-sm" id="kategoriNama{{ $category->id }}"
                                name="name" required maxlength="100" value="{{ $category->name }}">
                        </div>
                        <div class="col-12 col-lg-5">
                            <label class="form-label small" for="kategoriDeskripsi{{ $category->id }}">Deskripsi</label>
                            <input type="text" class="form-control form-control-sm" id="kategoriDeskripsi{{ $category->id }}"
                                name="description" maxlength="255" value="{{ $category->description }}">
                        </div>
                        <div class="col-4 col-lg-1">
                            <label class="form-label small" for="kategoriUrutan{{ $category->id }}">Urutan</label>
                            <input type="number" class="form-control form-control-sm" id="kategoriUrutan{{ $category->id }}"
                                name="sort_order" min="0" max="999" value="{{ $category->sort_order }}">
                        </div>
                        <div class="col-8 col-lg-2">
                            <button type="submit" class="btn btn-sm btn-outline-primary w-100">
                                <i class="bi bi-save me-1"></i>Simpan
                            </button>
                        </div>
                    </form>
                </div>
            @empty
                <p class="text-muted mb-0">Belum ada kategori. Tambahkan kategori sebelum menulis artikel.</p>
            @endforelse
        </div>
    </div>
@endsection
