@extends('layouts.toko-shell', [
    'title' => 'Pusat Bantuan',
    'activeNav' => 'bantuan',
    'heading' => 'Pusat Bantuan',
    'subheading' => 'Jawaban, panduan, dan aturan belanja di La Mamora.',
])

@section('content')
    <form method="GET" action="{{ route('kms.help') }}" class="catalog-toolbar" role="search">
        <label class="catalog-searchbar" for="helpSearch">
            <span aria-hidden="true">⌕</span>
            <input type="search" id="helpSearch" name="q" value="{{ $search }}"
                placeholder="Cari bantuan: retur, ukuran, pembayaran..." autocomplete="off">
        </label>
        <button type="submit" class="btn">Cari</button>
        @if($search !== '')
            <a href="{{ route('kms.help') }}" class="btn ghost">Reset</a>
        @endif
        <span class="catalog-count"><b>{{ $total }}</b> artikel bantuan</span>
    </form>

    @forelse($groups as $categoryName => $articles)
        <section class="panel mb-4">
            <div class="panel-head">
                <h2>{{ $categoryName }}</h2>
                <span class="count">{{ $articles->count() }} artikel</span>
            </div>
            <div class="list" style="padding: 20px 24px;">
                @foreach($articles as $article)
                    <article class="item">
                        <div class="item-head">
                            <b>
                                <a href="{{ route('kms.help.show', $article) }}" class="text-decoration-none">
                                    {{ $article->title }}
                                </a>
                            </b>
                            <span class="no">
                                {{ $article->typeLabel() }}
                                @if($article->updated_at)
                                    · {{ $article->updated_at->format('d M Y') }}
                                @endif
                            </span>
                        </div>
                        <p class="mb-0 mt-2" style="font-size: 14px; color: var(--muted);">
                            {{ $article->excerpt(200) }}
                        </p>
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <div class="empty ico">
            <div class="ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
            </div>
            <h2>Belum ada artikel bantuan</h2>
            <p>
                @if($search !== '')
                    Tidak ada artikel yang cocok dengan "{{ $search }}". Coba kata kunci lain.
                @else
                    Artikel bantuan akan tampil di sini setelah Manager menerbitkannya.
                @endif
            </p>
            @if($search !== '')
                <a href="{{ route('kms.help') }}" class="btn">Lihat Semua Bantuan</a>
            @endif
        </div>
    @endforelse
@endsection
