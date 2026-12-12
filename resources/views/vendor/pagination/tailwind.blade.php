@if ($paginator->hasPages())
    <nav class="lm-pagination" role="navigation" aria-label="Navigasi halaman">
        <div class="lm-pagination-inner">
            <div class="lm-pagination-side">
                @if ($paginator->onFirstPage())
                    <span class="lm-page-btn lm-page-btn--nav is-disabled" aria-disabled="true">
                        <svg class="lm-page-icon" viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 3 5 8l5 5"/></svg>
                        <span class="lm-page-label">Sebelumnya</span>
                    </span>
                @else
                    <a class="lm-page-btn lm-page-btn--nav" href="{{ $paginator->previousPageUrl() }}" rel="prev">
                        <svg class="lm-page-icon" viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 3 5 8l5 5"/></svg>
                        <span class="lm-page-label">Sebelumnya</span>
                    </a>
                @endif
            </div>

            <div class="lm-pagination-pages" aria-label="Nomor halaman">
                @foreach (($elements ?? []) as $element)
                    @if (is_string($element))
                        <span class="lm-page-btn lm-page-btn--dots" aria-disabled="true">{{ $element }}</span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span class="lm-page-btn is-active" aria-current="page">{{ $page }}</span>
                            @else
                                <a class="lm-page-btn" href="{{ $url }}" aria-label="Ke halaman {{ $page }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>

            <div class="lm-pagination-side lm-pagination-side--end">
                @if ($paginator->hasMorePages())
                    <a class="lm-page-btn lm-page-btn--nav" href="{{ $paginator->nextPageUrl() }}" rel="next">
                        <span class="lm-page-label">Berikutnya</span>
                        <svg class="lm-page-icon" viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg>
                    </a>
                @else
                    <span class="lm-page-btn lm-page-btn--nav is-disabled" aria-disabled="true">
                        <span class="lm-page-label">Berikutnya</span>
                        <svg class="lm-page-icon" viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg>
                    </span>
                @endif
            </div>
        </div>
        <p class="lm-pagination-meta">
            Menampilkan {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} dari {{ $paginator->total() }} data
        </p>
    </nav>
@endif
