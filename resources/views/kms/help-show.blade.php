@extends('layouts.toko-shell', [
    'title' => $article->title,
    'activeNav' => 'bantuan',
    'heading' => $article->category?->name ?? 'Pusat Bantuan',
    'subheading' => $article->typeLabel().' · diperbarui '.($article->updated_at?->format('d M Y') ?? '-'),
])

@section('content')
    <a href="{{ route('kms.help') }}" class="back mb-3">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
        <span>Kembali ke Pusat Bantuan</span>
    </a>

    <article class="panel mb-4">
        <div class="panel-head">
            <div>
                <h2>{{ $article->title }}</h2>
                <div style="font-size: 13px; color: var(--muted); margin-top: 4px;">
                    {{ $article->typeLabel() }}
                    @if($article->published_at)
                        · terbit {{ $article->published_at->format('d M Y') }}
                    @endif
                </div>
            </div>
        </div>
        <div style="padding: 24px;">
            @if($article->summary)
                <p class="lead" style="font-size: 16px; color: var(--muted);">{{ $article->summary }}</p>
            @endif
            <div class="lm-kms-body">
                {!! $article->bodyHtml() !!}
            </div>
        </div>
    </article>

    @if($related->isNotEmpty())
        <section class="panel">
            <div class="panel-head">
                <h2>Bantuan Terkait</h2>
                <span class="count">{{ $related->count() }} artikel</span>
            </div>
            <div class="list" style="padding: 20px 24px;">
                @foreach($related as $item)
                    <article class="item">
                        <div class="item-head">
                            <b>
                                <a href="{{ route('kms.help.show', $item) }}" class="text-decoration-none">
                                    {{ $item->title }}
                                </a>
                            </b>
                            <span class="no">{{ $item->typeLabel() }}</span>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif
@endsection
