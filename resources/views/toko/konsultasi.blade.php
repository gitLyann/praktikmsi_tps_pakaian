@extends('layouts.toko-shell', [
    'title' => $title ?? 'Konsultasi Gaya',
    'activeNav' => 'konsultasi',
    'heading' => $heading ?? 'Konsultasi Gaya',
    'subheading' => $subheading ?? '',
])

@section('content')
<div class="konsul-wrap">
    <div class="konsul-hero card-like">
        <div>
            <p class="eyebrow">5 · ES - Sistem Pakar</p>
            <h2 style="margin:6px 0 8px;font-size:28px;line-height:1.2;">Temukan outfit yang paling cocok</h2>
            <p class="muted" style="max-width:720px;margin:0;">Jawab beberapa pertanyaan singkat. Sistem akan mencocokkan jawaban kamu dengan aturan gaya dan menampilkan rekomendasi produk yang tersedia.</p>
        </div>
        <form action="{{ route('toko.konsultasi.ulang') }}" method="POST">
            @csrf
            <button type="submit" class="btn ghost">Mulai Ulang</button>
        </form>
    </div>

    <div class="konsul-progress card-like">
        <div class="konsul-progress-top">
            <span>Progress konsultasi</span>
            <strong>{{ $progress }}%</strong>
        </div>
        <div class="konsul-progress-bar" aria-hidden="true"><span style="width: {{ $progress }}%"></span></div>
        <div class="konsul-progress-meta">
            <span>{{ $total > 0 ? $currentIndex.' dari '.$total.' pertanyaan' : 'Belum ada pertanyaan aktif' }}</span>
            <span>{{ $mode === 'result' ? 'Hasil siap' : 'Satu pertanyaan per layar' }}</span>
        </div>
    </div>

    @if($mode === 'empty')
        <div class="konsul-card card-like">
            <p class="eyebrow">Konsultasi belum siap</p>
            <h3 class="konsul-question">Data aturan pakar belum tersedia.</h3>
            <p class="muted" style="margin-top:8px;">Seeder konsultasi belum dijalankan. Silakan hubungi admin untuk menyiapkan aturan pakar.</p>
            <div class="konsul-actions"><a href="{{ route('toko.index') }}" class="btn primary">Kembali ke Katalog</a></div>
        </div>
    @endif

    @if($mode === 'question' && $question)
        <div class="konsul-card card-like">
            <p class="eyebrow">Pertanyaan {{ $currentIndex }}</p>
            <h3 class="konsul-question">{{ $question->question }}</h3>
            <p class="muted" style="margin-top:6px;">Pilih jawaban yang paling sesuai. Kamu bisa kembali ke pertanyaan sebelumnya.</p>

            <form action="{{ route('toko.konsultasi.jawab') }}" method="POST" class="konsul-form" id="konsulAnswerForm">
                @csrf
                <input type="hidden" name="attribute_code" value="{{ $question->code }}">
                <div class="konsul-options">
                    @foreach($question->options as $option)
                        <label class="konsul-option {{ (string) $selectedValue === (string) $option->code ? 'is-selected' : '' }}">
                            <input type="radio" name="value" value="{{ $option->code }}" {{ (string) $selectedValue === (string) $option->code ? 'checked' : '' }}>
                            <span class="konsul-option-dot" aria-hidden="true"></span>
                            <span class="konsul-option-label">{{ $option->label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('value')
                    <div class="konsul-error">{{ $message }}</div>
                @enderror
            </form>

            <div class="konsul-actions">
                <div class="konsul-actions-left">
                    <form action="{{ route('toko.konsultasi.kembali') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn" {{ $currentIndex <= 1 ? 'disabled' : '' }}>Kembali</button>
                    </form>
                </div>
                <button type="submit" class="btn primary" form="konsulAnswerForm">Lanjut</button>
            </div>
        </div>
    @endif

    @if($mode === 'result')
        <div class="konsul-result-grid">
            <div class="konsul-card card-like">
                <p class="eyebrow">Hasil rekomendasi</p>
                <div class="konsul-result-head">
                    <div>
                        <h3 style="margin:0 0 6px;font-size:26px;">{{ $evaluation['conclusion']['style'] ?? 'Rekomendasi Gaya' }}</h3>
                        <p class="muted" style="margin:0;">{{ $evaluation['fallback'] ? 'Belum ada aturan yang cocok persis. Kami tampilkan rekomendasi terbaik yang tersedia.' : 'Aturan pakar menemukan kecocokan berdasarkan jawaban kamu.' }}</p>
                    </div>
                    <div class="konsul-confidence {{ $evaluation['fallback'] ? 'is-fallback' : '' }}">
                        <span>Confidence</span>
                        <strong>{{ $evaluation['confidence'] }}%</strong>
                    </div>
                </div>

                <div class="konsul-badges">
                    @foreach((array) ($evaluation['conclusion']['categories'] ?? []) as $cat)
                        <span class="konsul-badge">{{ $cat }}</span>
                    @endforeach
                    @if(!empty($evaluation['conclusion']['color_tone']))
                        <span class="konsul-badge soft">Warna: {{ $evaluation['conclusion']['color_tone'] }}</span>
                    @endif
                    @if($evaluation['fallback'])
                        <span class="konsul-badge warn">Rekomendasi awal</span>
                    @endif
                </div>

                @if(!empty($evaluation['conclusion']['tip']))
                    <div class="konsul-tip">
                        <strong>Tip gaya:</strong> {{ $evaluation['conclusion']['tip'] }}
                    </div>
                @endif

                <details class="konsul-why">
                    <summary>Kenapa rekomendasi ini?</summary>
                    <ul>
                        @foreach($evaluation['explanation'] as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                </details>

                <div class="konsul-answer-list">
                    <h4 style="margin:0 0 10px;font-size:15px;">Jawaban kamu</h4>
                    <div class="konsul-answer-chips">
                        @foreach($answerLabels as $a)
                            <span class="konsul-answer-chip"><b>{{ $a['attribute'] }}:</b> {{ $a['label'] }}</span>
                        @endforeach
                    </div>
                </div>

                <div class="konsul-actions" style="margin-top:18px;">
                    <form action="{{ route('toko.konsultasi.kembali') }}" method="POST">@csrf<button type="submit" class="btn ghost">Ubah Jawaban Terakhir</button></form>
                    <form action="{{ route('toko.konsultasi.ulang') }}" method="POST">@csrf<button type="submit" class="btn">Mulai Ulang</button></form>
                </div>
            </div>

            <div class="konsul-card card-like">
                <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:14px;">
                    <div>
                        <p class="eyebrow">Produk cocok</p>
                        <h3 style="margin:0;font-size:20px;">Rekomendasi produk</h3>
                    </div>
                    <a href="{{ route('toko.index') }}" class="btn ghost">Lihat katalog</a>
                </div>

                @if($products->isEmpty())
                    <div class="konsul-empty">Belum ada produk yang cocok saat ini. Coba ulangi konsultasi dengan budget atau preferensi berbeda.</div>
                @else
                    <div class="konsul-products">
                        @foreach($products as $product)
                            <a class="konsul-product" href="{{ route('toko.show', $product) }}">
                                <div class="konsul-product-media">
                                    @if($product->image)
                                        <img src="{{ asset($product->image) }}" alt="{{ $product->name }}" loading="lazy">
                                    @else
                                        <div class="konsul-product-fallback">LaM</div>
                                    @endif
                                </div>
                                <div class="konsul-product-body">
                                    <div class="konsul-product-cat">{{ $product->category->name ?? 'Produk' }}</div>
                                    <div class="konsul-product-name">{{ $product->name }}</div>
                                    <div class="konsul-product-meta">Stok {{ $product->stock }} · Rp {{ number_format((float) $product->price, 0, ',', '.') }}</div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
