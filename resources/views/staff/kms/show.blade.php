@extends('layouts.app', [
    'title' => $article->title,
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

    <div class="mb-4">
        <a href="{{ route('staff.kms.index') }}" class="small text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Pusat Pengetahuan
        </a>
        <h3 class="mb-1 mt-2">{{ $article->title }}</h3>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <span class="badge {{ $badgeType[$article->type] ?? 'bg-secondary' }}">{{ $article->typeLabel() }}</span>
            <span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $article->category?->name ?? 'Umum' }}</span>
            <span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $article->visibilityLabel() }}</span>
            <span class="small text-muted">
                Terbit {{ $article->published_at?->format('d M Y') ?? '-' }}
                @if($article->creator)
                    · oleh {{ $article->creator->name }}
                @endif
            </span>
        </div>
    </div>

    @if(session('success'))
        <x-ui.toast type="success" class="mb-3">{{ session('success') }}</x-ui.toast>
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

    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                        <div class="small text-muted">
                            Diperbarui {{ $article->updated_at?->format('d M Y H:i') }}
                            @if($article->relatedFeatureLabel())
                                · SOP terkait {{ $article->relatedFeatureLabel() }}
                            @endif
                        </div>
                        @if($isRead)
                            <span class="badge bg-success"><i class="bi bi-check2 me-1"></i>Sudah dibaca</span>
                        @else
                            <form method="POST" action="{{ route('staff.kms.read', $article) }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="bi bi-bookmark-check me-1"></i>Tandai Sudah Dibaca
                                </button>
                            </form>
                        @endif
                    </div>

                    @if($article->summary)
                        <p class="lead fs-6 text-muted">{{ $article->summary }}</p>
                    @endif

                    <div class="lm-kms-body">
                        {!! $article->bodyHtml() !!}
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header">
                    <h5 class="lm-section-title mb-0"><i class="bi bi-chat-left-text me-2"></i>Kirim Masukan / Usulan</h5>
                </div>
                <div class="card-body">
                    <p class="small text-muted">
                        Lihat langkah yang kurang jelas atau sudah tidak sesuai? Kirim usulan agar Manager dapat
                        memperbarui SOP ini.
                    </p>
                    <form method="POST" action="{{ route('staff.kms.feedback.store', $article) }}" class="mb-4">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label" for="kmsFeedback">Masukan</label>
                            <textarea class="form-control" id="kmsFeedback" name="message" rows="3" required minlength="5" maxlength="1000"
                                placeholder="Contoh: Langkah konfirmasi perlu menambahkan pengecekan kode pembayaran.">{{ old('message') }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-send me-1"></i>Kirim Masukan
                        </button>
                    </form>

                    <h6 class="fw-semibold">Masukan Saya</h6>
                    @forelse($ownFeedback as $item)
                        <div class="border rounded-3 p-3 mb-2">
                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                                <span class="small text-muted">{{ $item->created_at?->format('d M Y H:i') }}</span>
                                <span class="badge {{ $item->status === 'accepted' ? 'bg-success' : ($item->status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') }}">
                                    {{ $item->statusLabel() }}
                                </span>
                            </div>
                            <p class="mb-1 mt-2">{{ $item->message }}</p>
                            @if($item->review_note)
                                <div class="small text-muted">
                                    Catatan Manager: {{ $item->review_note }}
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="small text-muted mb-0">Anda belum mengirim masukan untuk artikel ini.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card shadow-sm border-0">
                <div class="card-header">
                    <h5 class="lm-section-title mb-0"><i class="bi bi-journals me-2"></i>Artikel Terkait</h5>
                </div>
                <div class="card-body">
                    @forelse($related as $item)
                        <a href="{{ route('staff.kms.show', $item) }}" class="d-block text-decoration-none border-bottom py-2">
                            <div class="fw-semibold">{{ $item->title }}</div>
                            <div class="small text-muted">{{ $item->typeLabel() }} · {{ $item->published_at?->format('d M Y') }}</div>
                        </a>
                    @empty
                        <p class="small text-muted mb-0">Belum ada artikel lain pada kategori ini.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
