@extends('layouts.app', [
    'title' => $article->title,
    'sidebar' => true,
    'activeRoute' => 'admin.kms',
    'dashboardRoute' => 'admin.dashboard',
    'topbarEyebrow' => '7 · KMS',
])

@section('content')
    @php
        $readPercent = \App\Models\KnowledgeArticle::readPercent($staffCount, $staffReads);
        $badgeType = [
            'sop' => 'bg-primary bg-opacity-10 text-primary',
            'panduan' => 'bg-info bg-opacity-10 text-info',
            'aturan' => 'bg-warning bg-opacity-10 text-warning',
            'faq' => 'bg-secondary bg-opacity-10 text-secondary',
        ];
    @endphp

    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
        <div>
            <a href="{{ route('admin.kms') }}" class="small text-decoration-none">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke daftar
            </a>
            <h3 class="mb-1 mt-2">{{ $article->title }}</h3>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                <span class="badge {{ $badgeType[$article->type] ?? 'bg-secondary' }}">{{ $article->typeLabel() }}</span>
                <span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $article->visibilityLabel() }}</span>
                <span class="badge {{ $article->status === 'published' ? 'bg-success' : 'bg-secondary' }}">{{ $article->statusLabel() }}</span>
                <span class="small text-muted">{{ $article->category?->name ?? 'Tanpa kategori' }}</span>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('admin.kms.articles.edit', $article) }}" class="btn btn-outline-primary">
                <i class="bi bi-pencil-square me-1"></i>Ubah
            </a>
            @if($article->status === 'published')
                <form method="POST" action="{{ route('admin.kms.articles.draft', $article) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-warning">
                        <i class="bi bi-arrow-down-circle me-1"></i>Tarik ke Draft
                    </button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.kms.articles.publish', $article) }}">
                    @csrf
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-send-check me-1"></i>Terbitkan
                    </button>
                </form>
            @endif
            <form method="POST" action="{{ route('admin.kms.articles.destroy', $article) }}"
                onsubmit="return confirm('Hapus artikel ini beserta riwayat baca dan masukannya?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger">
                    <i class="bi bi-trash me-1"></i>Hapus
                </button>
            </form>
        </div>
    </div>

    @if(session('success'))
        <x-ui.toast type="success" class="mb-3">{{ session('success') }}</x-ui.toast>
    @endif

    <div class="row g-4">
        <div class="col-12 col-xl-8">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-body">
                    @if($article->summary)
                        <p class="lead fs-6 text-muted">{{ $article->summary }}</p>
                    @endif
                    <div class="lm-kms-body">
                        {!! $article->bodyHtml() !!}
                    </div>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="lm-section-title mb-0"><i class="bi bi-chat-left-text me-2"></i>Masukan Staf</h5>
                    <span class="badge bg-primary bg-opacity-10 text-primary">{{ $feedback->count() }} masukan</span>
                </div>
                <div class="card-body">
                    @forelse($feedback as $item)
                        <div class="border rounded-3 p-3 mb-3">
                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                                <div>
                                    <div class="fw-semibold">{{ $item->user?->name ?? 'Pengguna dihapus' }}</div>
                                    <div class="small text-muted">{{ $item->created_at?->diffForHumans() }}</div>
                                </div>
                                <span class="badge {{ $item->status === 'accepted' ? 'bg-success' : ($item->status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') }}">
                                    {{ $item->statusLabel() }}
                                </span>
                            </div>
                            <p class="mb-2 mt-2">{{ $item->message }}</p>

                            @if($item->status !== 'pending')
                                <div class="small text-muted mb-2">
                                    Ditinjau {{ $item->reviewer?->name ?? '-' }} · {{ $item->reviewed_at?->format('d M Y H:i') }}
                                    @if($item->review_note)
                                        <div class="mt-1"><strong>Catatan:</strong> {{ $item->review_note }}</div>
                                    @endif
                                </div>
                            @else
                                <form method="POST" action="{{ route('admin.kms.feedback.review', $item) }}" class="mt-2">
                                    @csrf
                                    <div class="mb-2">
                                        <label class="form-label small" for="catatan{{ $item->id }}">Catatan Tinjauan</label>
                                        <textarea class="form-control form-control-sm" id="catatan{{ $item->id }}"
                                            name="review_note" rows="2" maxlength="1000"
                                            placeholder="Alasan diterima/ditolak atau arahan pembaruan SOP"></textarea>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button type="submit" name="decision" value="accepted" class="btn btn-sm btn-success">
                                            <i class="bi bi-check2-circle me-1"></i>Terima
                                        </button>
                                        <button type="submit" name="decision" value="rejected" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-x-circle me-1"></i>Tolak
                                        </button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="text-muted mb-0">Belum ada masukan untuk artikel ini.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header">
                    <h5 class="lm-section-title mb-0"><i class="bi bi-info-circle me-2"></i>Informasi Artikel</h5>
                </div>
                <div class="card-body small">
                    <div class="mb-2"><span class="text-muted">Slug:</span> <code>{{ $article->slug }}</code></div>
                    <div class="mb-2"><span class="text-muted">Fitur terkait:</span> {{ $article->relatedFeatureLabel() ?? '-' }}</div>
                    <div class="mb-2"><span class="text-muted">Dibuat oleh:</span> {{ $article->creator?->name ?? '-' }}</div>
                    <div class="mb-2"><span class="text-muted">Diperbarui oleh:</span> {{ $article->updater?->name ?? '-' }}</div>
                    <div class="mb-2"><span class="text-muted">Dibuat:</span> {{ $article->created_at?->format('d M Y H:i') }}</div>
                    <div class="mb-2"><span class="text-muted">Diperbarui:</span> {{ $article->updated_at?->format('d M Y H:i') }}</div>
                    <div class="mb-0"><span class="text-muted">Terbit:</span> {{ $article->published_at?->format('d M Y H:i') ?? 'Belum terbit' }}</div>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header">
                    <h5 class="lm-section-title mb-0"><i class="bi bi-eye me-2"></i>Keterbacaan Staf</h5>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-end mb-2">
                        <span class="display-6">{{ $readPercent }}%</span>
                        <span class="small text-muted">{{ $staffReads }}/{{ $staffCount }} staf</span>
                    </div>
                    <div class="progress mb-3" style="height: 8px;">
                        <div class="progress-bar bg-success" role="progressbar" style="width: {{ $readPercent }}%;"
                            aria-valuenow="{{ $readPercent }}" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>

                    @forelse($readers as $read)
                        <div class="d-flex justify-content-between small border-top py-2">
                            <span>{{ $read->user?->name ?? 'Pengguna dihapus' }}</span>
                            <span class="text-muted">{{ $read->read_at?->format('d M Y H:i') }}</span>
                        </div>
                    @empty
                        <p class="small text-muted mb-0">Belum ada staf yang menandai artikel ini sudah dibaca.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection
