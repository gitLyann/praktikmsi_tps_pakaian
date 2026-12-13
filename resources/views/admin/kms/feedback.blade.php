@extends('layouts.app', [
    'title' => 'Tinjau Masukan KMS',
    'sidebar' => true,
    'activeRoute' => 'admin.kms',
    'dashboardRoute' => 'admin.dashboard',
    'topbarEyebrow' => '7 · KMS',
])

@section('content')
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
        <div>
            <h3 class="mb-1">Tinjau Masukan Staf</h3>
            <p class="text-muted mb-0">
                Masukan staf menjadi bahan pembaruan SOP. Terima usulan yang relevan atau tolak dengan catatan
                agar staf tahu alasannya.
            </p>
        </div>
        <a href="{{ route('admin.kms') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke KMS
        </a>
    </div>

    @if(session('success'))
        <x-ui.toast type="success" class="mb-3">{{ session('success') }}</x-ui.toast>
    @endif

    <div class="lm-metric-row mb-4">
        <div class="lm-metric">
            <div class="lm-metric-label">Menunggu Tinjauan</div>
            <div class="lm-metric-value {{ $counts['pending'] > 0 ? 'is-danger' : '' }}">{{ $counts['pending'] }}</div>
        </div>
        <div class="lm-metric">
            <div class="lm-metric-label">Diterima</div>
            <div class="lm-metric-value is-success">{{ $counts['accepted'] }}</div>
        </div>
        <div class="lm-metric">
            <div class="lm-metric-label">Ditolak</div>
            <div class="lm-metric-value">{{ $counts['rejected'] }}</div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('admin.kms.feedback') }}" class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="feedbackStatus">Status Masukan</label>
                    <select class="form-select" id="feedbackStatus" name="status">
                        <option value="all">Semua</option>
                        @foreach(\App\Models\KnowledgeFeedback::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-funnel me-1"></i>Terapkan
                    </button>
                </div>
                <div class="col-6 col-md-4">
                    <a href="{{ route('admin.kms.feedback') }}" class="btn btn-outline-secondary w-100">Reset</a>
                </div>
            </form>
        </div>
    </div>

    @forelse($feedback as $item)
        <div class="card shadow-sm border-0 mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <div class="fw-semibold">
                            <a href="{{ route('admin.kms.articles.show', $item->article) }}" class="text-decoration-none">
                                {{ $item->article?->title ?? 'Artikel dihapus' }}
                            </a>
                        </div>
                        <div class="small text-muted">
                            Dari {{ $item->user?->name ?? 'Pengguna dihapus' }} · {{ $item->created_at?->format('d M Y H:i') }}
                        </div>
                    </div>
                    <span class="badge {{ $item->status === 'accepted' ? 'bg-success' : ($item->status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark') }}">
                        {{ $item->statusLabel() }}
                    </span>
                </div>

                <p class="mb-2 mt-3">{{ $item->message }}</p>

                @if($item->status !== 'pending')
                    <div class="small text-muted mb-2">
                        Ditinjau {{ $item->reviewer?->name ?? '-' }} · {{ $item->reviewed_at?->format('d M Y H:i') }}
                        @if($item->review_note)
                            <div class="mt-1"><strong>Catatan:</strong> {{ $item->review_note }}</div>
                        @endif
                    </div>
                @else
                    <form method="POST" action="{{ route('admin.kms.feedback.review', $item) }}" class="mt-3">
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
        </div>
    @empty
        <x-ui.empty-state icon="bi-chat-left-text" title="Belum ada masukan"
            description="Masukan dari staf akan muncul di sini setelah mereka mengirim usulan pada artikel." />
    @endforelse

    <div class="mt-3">
        {{ $feedback->links() }}
    </div>
@endsection
