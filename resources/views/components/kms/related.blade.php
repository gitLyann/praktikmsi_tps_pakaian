@props([
    'feature',
    'limit' => 3,
    'title' => 'SOP terkait',
])

@php
    $articles = \App\Models\KnowledgeArticle::query()
        ->forFeature($feature)
        ->orderBy('title')
        ->limit($limit)
        ->get();
@endphp

@if($articles->isNotEmpty())
    <div {{ $attributes->class(['card', 'shadow-sm', 'border-0']) }}>
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="lm-section-title mb-0">
                <i class="bi bi-journal-bookmark me-2"></i>{{ $title }}
            </h5>
            <a href="{{ route('staff.kms.index') }}" class="btn btn-sm btn-outline-secondary">
                Pusat Pengetahuan
            </a>
        </div>
        <div class="card-body">
            <div class="list-group list-group-flush">
                @foreach($articles as $article)
                    <a href="{{ route('staff.kms.show', $article) }}"
                        class="list-group-item list-group-item-action px-0">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <span class="fw-semibold">{{ $article->title }}</span>
                            <span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $article->typeLabel() }}</span>
                        </div>
                        <div class="small text-muted">{{ $article->excerpt(120) }}</div>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endif
