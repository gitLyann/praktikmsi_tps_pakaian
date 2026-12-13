@extends('layouts.app', [
    'title' => $mode === 'edit' ? 'Ubah Artikel KMS' : 'Tulis Artikel KMS',
    'sidebar' => true,
    'activeRoute' => 'admin.kms',
    'dashboardRoute' => 'admin.dashboard',
    'topbarEyebrow' => '7 · KMS',
])

@section('content')
    @php
        $isEdit = $mode === 'edit';
    @endphp

    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
        <div>
            <h3 class="mb-1">{{ $isEdit ? 'Ubah Artikel Pengetahuan' : 'Tulis Artikel Pengetahuan' }}</h3>
            <p class="text-muted mb-0">
                Isi artikel memakai Markdown. Artikel berstatus <strong>Terbit</strong> dan visibilitas
                <strong>Publik</strong> akan tampil di halaman Bantuan pelanggan.
            </p>
        </div>
        <a href="{{ route('admin.kms') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar
        </a>
    </div>

    @if($errors->any())
        <x-ui.toast type="danger" class="mb-3">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $errorMessage)
                    <li>{{ $errorMessage }}</li>
                @endforeach
            </ul>
        </x-ui.toast>
    @endif

    <form method="POST" action="{{ $isEdit ? route('admin.kms.articles.update', $article) : route('admin.kms.articles.store') }}">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <div class="row g-4">
            <div class="col-12 col-xl-8">
                <div class="card shadow-sm border-0">
                    <div class="card-header">
                        <h5 class="lm-section-title mb-0"><i class="bi bi-journal-text me-2"></i>Isi Artikel</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="kmsTitle">Judul <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="kmsTitle" name="title" required maxlength="200"
                                value="{{ old('title', $article->title) }}" placeholder="Contoh: SOP Konfirmasi Transaksi">
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="kmsSummary">Ringkasan</label>
                            <input type="text" class="form-control" id="kmsSummary" name="summary" maxlength="255"
                                value="{{ old('summary', $article->summary) }}"
                                placeholder="Satu kalimat yang tampil pada daftar artikel">
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="kmsBody">Isi (Markdown) <span class="text-danger">*</span></label>
                            <textarea class="form-control font-monospace" id="kmsBody" name="body" rows="18" required
                                placeholder="# Tujuan&#10;&#10;Jelaskan tujuan SOP...&#10;&#10;## Langkah&#10;&#10;1. Langkah pertama...">{{ old('body', $article->body) }}</textarea>
                            <div class="form-text">
                                Gunakan <code>#</code> untuk judul bagian, <code>-</code> untuk daftar, dan <code>**teks**</code> untuk penekanan.
                                HTML mentah akan di-escape demi keamanan.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-4">
                <div class="card shadow-sm border-0 mb-4">
                    <div class="card-header">
                        <h5 class="lm-section-title mb-0"><i class="bi bi-sliders me-2"></i>Pengaturan</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="kmsCategory">Kategori <span class="text-danger">*</span></label>
                            <select class="form-select" id="kmsCategory" name="knowledge_category_id" required>
                                <option value="">-- Pilih Kategori --</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}" @selected((int) old('knowledge_category_id', $article->knowledge_category_id) === $category->id)>
                                        {{ $category->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="kmsType">Jenis <span class="text-danger">*</span></label>
                            <select class="form-select" id="kmsType" name="type" required>
                                @foreach(\App\Models\KnowledgeArticle::TYPES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('type', $article->type) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="kmsVisibility">Visibilitas <span class="text-danger">*</span></label>
                            <select class="form-select" id="kmsVisibility" name="visibility" required>
                                @foreach(\App\Models\KnowledgeArticle::VISIBILITIES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('visibility', $article->visibility) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Internal hanya untuk staf dan manager. Publik juga tampil di Pusat Bantuan.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="kmsStatus">Status <span class="text-danger">*</span></label>
                            <select class="form-select" id="kmsStatus" name="status" required>
                                @foreach(\App\Models\KnowledgeArticle::STATUSES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('status', $article->status) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="kmsFeature">SOP Terkait Fitur</label>
                            <select class="form-select" id="kmsFeature" name="related_feature">
                                <option value="">Tidak ditautkan</option>
                                @foreach(\App\Models\KnowledgeArticle::RELATED_FEATURES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('related_feature', $article->related_feature) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">SOP dengan fitur yang sama tampil otomatis di halaman terkait.</div>
                        </div>

                        @if($isEdit)
                            <div class="small text-muted">
                                Slug: <code>{{ $article->slug }}</code><br>
                                Dibuat {{ $article->created_at?->format('d M Y H:i') }}
                                @if($article->published_at)
                                    <br>Terbit {{ $article->published_at->format('d M Y H:i') }}
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">
                        <i class="bi bi-save me-1"></i>{{ $isEdit ? 'Simpan Perubahan' : 'Simpan Artikel' }}
                    </button>
                    <a href="{{ route('admin.kms') }}" class="btn btn-outline-secondary">Batal</a>
                </div>
            </div>
        </div>
    </form>
@endsection
