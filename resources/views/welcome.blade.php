<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>La Mamora - Toko Outfit Official</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="{{ asset('css/la-mamora.css') }}" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:var(--lm-font,'Inter',sans-serif);color:#24324A;background:#FAFAF8;line-height:1.6;-webkit-font-smoothing:antialiased}
a{color:inherit;text-decoration:none}
button,input,textarea,select{font:inherit;color:inherit}
button{cursor:pointer;border:0;background:none}
img{display:block;max-width:100%}
:focus-visible{outline:2px solid rgba(36,50,74,.35);outline-offset:3px}
section{scroll-margin-top:88px}
.wrap{max-width:1280px;margin:0 auto;padding:0 80px}
@media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important;scroll-behavior:auto!important}}

/* Nav */
header{position:fixed;inset:0 0 auto;z-index:60;background:rgba(247,245,242,.95);backdrop-filter:blur(12px);border-bottom:1px solid transparent;transition:border-color .2s}
header.scrolled{border-color:#E7E3DD}
.nav{display:flex;align-items:center;justify-content:space-between;height:80px;gap:24px;position:relative}
.logo{display:flex;align-items:center;gap:10px;font-weight:700;font-size:28px;letter-spacing:-.5px;color:#24324A;flex-shrink:0}
.logo .lm-logo-svg{width:38px;height:38px;display:block}
.menu{display:flex;gap:32px;list-style:none;font-size:14px;font-weight:500;position:absolute;left:50%;transform:translateX(-50%)}
.menu>li{position:relative}
.menu a.link,.menu button.link{padding:4px 0;display:inline-flex;align-items:center;gap:4px;color:#6F7A8A;background:none;border:0;font:inherit;cursor:pointer}
.menu a.link:hover,.menu button.link:hover,.menu a.active,.menu button.active{color:#24324A}
.menu a.active,.menu button.active{font-weight:600}
.drop{position:absolute;top:calc(100% + 10px);left:-14px;min-width:190px;background:#fff;border:1px solid #ECE8E2;border-radius:14px;padding:8px;box-shadow:0 12px 32px rgba(36,50,74,.08);opacity:0;visibility:hidden;transform:translateY(6px);transition:.18s}
.menu li:hover .drop,.menu li:focus-within .drop{opacity:1;visibility:visible;transform:none}
.drop a{display:block;padding:10px 12px;border-radius:10px;font-size:14px;color:#5F6B7A}
.drop a:hover{background:#F7F5F2;color:#24324A}
.auth{display:flex;gap:12px;align-items:center}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:14px 28px;border-radius:12px;font-size:14px;font-weight:600;transition:.18s;line-height:1;white-space:nowrap}
.btn.dark{background:#24324A;color:#fff}
.btn.dark:hover{background:#1c283b;transform:translateY(-1px)}
.btn.line{border:1px solid #D5CEC4;background:transparent;color:#24324A}
.btn.line:hover{border-color:#24324A;background:#fff}
.btn.soft{background:#E8DDD0;color:#24324A}
.btn.soft:hover{background:#ddd0bf}
.btn.sm{padding:10px 18px;font-size:13px;border-radius:10px}
.cart-link{position:relative}
.cart-badge{position:absolute;top:-6px;right:-6px;background:#24324A;color:#fff;border-radius:99px;padding:1px 7px;font-size:10px;font-weight:700;line-height:1.5}
.burger{display:none;font-size:22px;color:#24324A;padding:8px;margin-left:auto}

/* Hero */
#home{padding:152px 0 72px;background:#F7F5F2}
.hero{display:grid;grid-template-columns:1fr 560px;gap:64px;align-items:center}
.eyebrow{display:inline-flex;align-items:center;padding:8px 14px;border-radius:100px;background:#EDE7DF;color:#7A6248;font-size:12px;font-weight:600;letter-spacing:.5px;margin-bottom:28px}
.hero h1{font-size:56px;line-height:64px;font-weight:700;letter-spacing:-1.5px;color:#24324A;max-width:560px}
.hero-desc{margin-top:28px;color:#6F7A8A;max-width:500px;font-size:16px;line-height:28px}
.hero-actions{display:flex;gap:12px;margin-top:28px;flex-wrap:wrap}
.hero-stats{display:flex;gap:40px;margin-top:28px;padding-top:16px}
.hero-stats b{display:block;font-size:24px;font-weight:700;color:#24324A;line-height:1.2}
.hero-stats span{display:block;font-size:13px;color:#6F7A8A;margin-top:2px}
.hero-visual{background:#E8E2D9;border-radius:24px;height:576px;position:relative;overflow:hidden;display:flex;align-items:flex-end;padding:24px}
.hero-visual .placeholder-art{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:120px;background:linear-gradient(160deg,#E8E2D9 0%,#D8CEC0 100%);color:rgba(36,50,74,.85)}
.hero-visual img.hero-img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.hero-overlay{position:relative;z-index:1;display:flex;align-items:center;gap:12px;background:rgba(255,255,255,.9);border:1px solid rgba(255,255,255,.9);border-radius:16px;padding:16px 20px;backdrop-filter:blur(8px);max-width:330px}
.hero-overlay .dot{width:40px;height:40px;border-radius:50%;background:#C89B72;flex-shrink:0}
.hero-overlay b{display:block;font-size:14px;font-weight:600;color:#24324A}
.hero-overlay span{display:block;font-size:12px;color:#6F7A8A;margin-top:2px}

/* Sections */
.sec{padding:72px 0}
.sec-head{display:flex;align-items:flex-end;justify-content:space-between;gap:24px;margin-bottom:32px}
.sec-head .ey{font-size:12px;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;color:#8A7A66;margin-bottom:8px}
.sec-head h2{font-size:36px;line-height:1.22;font-weight:700;letter-spacing:-.8px;color:#24324A}
.sec-head p{color:#6F7A8A;margin-top:12px;max-width:560px;line-height:1.7}
.sec-head .link{font-size:14px;font-weight:600;color:#24324A;white-space:nowrap;flex-shrink:0}
.sec-head .link:hover{color:#7A6248}

/* Categories */
#kategori{background:#FAFAF8}
.cat-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:20px}
.cat-card{background:#fff;border:1px solid #ECE8E2;border-radius:20px;padding:20px;transition:.2s;display:block}
.cat-card:hover{transform:translateY(-2px);box-shadow:0 12px 28px rgba(36,50,74,.06)}
.cat-card .im{height:140px;border-radius:14px;display:grid;place-items:center;font-size:42px;margin-bottom:14px}
.cat-card h3{font-size:16px;font-weight:600;color:#24324A;margin-bottom:4px}
.cat-card p{font-size:13px;color:#6F7A8A;line-height:1.5}

/* Products */
#koleksi,#terlaris{background:#fff}
#rekomendasi{background:#FAFAF8}
.prod-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:24px}
.p-card{background:#FAFAF8;border:1px solid #ECE8E2;border-radius:20px;overflow:hidden;transition:.2s;display:flex;flex-direction:column}
.p-card:hover{transform:translateY(-2px);box-shadow:0 12px 28px rgba(36,50,74,.06)}
.p-img{height:320px;background:#EFEAE2;position:relative;display:grid;place-items:center;font-size:72px;overflow:hidden}
.p-img img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.p-fav,.p-tag{position:absolute;z-index:1}
.p-fav{top:16px;right:16px;width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.85);display:grid;place-items:center;font-size:16px;color:#24324A}
.p-tag{top:16px;left:16px;font-size:10px;font-weight:700;background:#fff;color:#24324A;padding:5px 10px;border-radius:99px;border:1px solid #ECE8E2}
.p-tag.out{background:#f6dedd;color:#b85450;border-color:transparent}
.p-body{padding:20px;display:flex;flex-direction:column;flex:1}
.p-cat{font-size:12px;font-weight:500;color:#8A7A66;letter-spacing:.3px;margin-bottom:4px}
.p-body h3{font-size:16px;font-weight:600;color:#24324A;margin-bottom:12px;line-height:1.35}
.p-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:auto}
.p-price{font-size:15px;font-weight:600;color:#24324A}
.p-add{background:#24324A;color:#fff;padding:8px 12px;border-radius:10px;font-size:12px;font-weight:600;border:0;cursor:pointer}
.p-add:hover{background:#1c283b}
.p-add:disabled{opacity:.45;cursor:not-allowed}
.rec-note{display:inline-flex;align-items:center;gap:8px;font-size:13px;color:#6F7A8A;background:#fff;border:1px solid #ECE8E2;border-radius:99px;padding:8px 14px;margin-bottom:20px}
.rec-note b{color:#24324A}
.rec-why{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}
.rec-why span{font-size:11px;font-weight:600;background:#EDE7DF;color:#7A6248;padding:4px 10px;border-radius:99px}
.empty-note{grid-column:1/-1;text-align:center;color:#6F7A8A;padding:40px 20px;font-size:14px;background:#FAFAF8;border:1px dashed #D5CEC4;border-radius:20px}

/* Value */
#nilai{background:#F7F5F2}
.value-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:24px}
.value-card{background:#fff;border:1px solid #ECE8E2;border-radius:20px;padding:28px}
.value-icon{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;font-size:18px;margin-bottom:14px}
.value-card h3{font-size:18px;font-weight:600;color:#24324A;margin-bottom:8px}
.value-card p{font-size:14px;color:#6F7A8A;line-height:24px}

/* CTA */
#cta{background:#24324A;padding:72px 80px;text-align:center}
#cta h2{font-size:42px;line-height:1.2;font-weight:700;letter-spacing:-1px;color:#fff;margin-bottom:20px}
#cta p{font-size:16px;line-height:28px;color:#C9D2DE;max-width:560px;margin:0 auto 28px}

/* Footer */
footer{background:#F7F5F2;padding:56px 0 40px}
.footer-top{display:flex;justify-content:space-between;gap:40px;padding-bottom:28px}
.footer-brand{max-width:320px}
.footer-brand .logo{margin-bottom:12px;font-size:24px}
.footer-brand p{font-size:14px;line-height:24px;color:#6F7A8A}
.footer-cols{display:flex;gap:80px}
.footer-col h4{font-size:13px;font-weight:600;color:#24324A;margin-bottom:10px}
.footer-col a,.footer-col span{display:block;font-size:14px;line-height:28px;color:#6F7A8A}
.footer-col a:hover{color:#24324A}
.footer-line{height:1px;background:#E7E3DD;margin-bottom:28px}
.footer-copy{font-size:13px;color:#8A9099}

/* Modal / toast */
dialog{border:0;border-radius:22px;padding:28px;width:min(400px,92vw);margin:auto;background:#fff;color:#24324A;box-shadow:0 24px 60px rgba(36,50,74,.18)}
dialog::backdrop{background:rgba(36,50,74,.42);backdrop-filter:blur(3px)}
.seg{display:grid;grid-template-columns:1fr 1fr;background:#F3EFE9;border-radius:99px;padding:4px;margin-bottom:20px}
.seg button{padding:10px;border-radius:99px;font-size:13px;font-weight:600;color:#5F6B7A}
.seg button.on{background:#fff;color:#24324A;box-shadow:0 2px 8px rgba(36,50,74,.06)}
dialog form{display:grid;gap:12px}
dialog label{font-size:12px;font-weight:600;display:grid;gap:6px;color:#24324A}
dialog label[hidden]{display:none}
dialog input{border:1px solid #E3DDD4;border-radius:12px;padding:12px 14px;background:#F7F5F2;color:#24324A;width:100%}
dialog input:focus{outline:0;border-color:rgba(36,50,74,.35);box-shadow:0 0 0 3px rgba(36,50,74,.08)}
dialog input.err{border-color:#b85450}
.close{position:absolute;top:14px;right:16px;font-size:18px;color:#6F7A8A;background:none;border:0}
.msg{font-size:12px;color:#5f8a64;min-height:16px;font-weight:600}
.field-err{font-size:11px;color:#b85450;font-weight:600}
.toast{position:fixed;bottom:24px;left:50%;transform:translate(-50%,80px);background:#24324A;color:#fff;padding:12px 22px;border-radius:99px;font-size:13px;transition:.3s;z-index:99;box-shadow:0 12px 30px rgba(36,50,74,.2)}
.toast.show{transform:translate(-50%,0)}
.m-auth{display:none}

@media(max-width:1200px){.cat-grid{grid-template-columns:repeat(3,1fr)}.prod-grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:1024px){
  .wrap{padding:0 24px}
  .menu{display:none;position:absolute;top:80px;left:0;right:0;transform:none;flex-direction:column;gap:0;background:#fff;border-bottom:1px solid #E7E3DD;padding:12px 24px 20px;box-shadow:0 12px 24px rgba(36,50,74,.04)}
  .menu.open{display:flex}
  .menu>li{padding:10px 0}
  .drop{position:static;opacity:1;visibility:visible;transform:none;box-shadow:none;border:0;padding:4px 0 0 12px;min-width:0}
  .auth{display:none}.burger{display:block}
  .m-auth{display:flex!important;gap:10px;padding-top:12px}
  .hero{grid-template-columns:1fr;gap:32px}.hero h1{font-size:44px;line-height:1.15;max-width:none}
  .hero-visual{height:420px}
  .sec-head{flex-direction:column;align-items:flex-start}
  .value-grid{grid-template-columns:1fr}
  .footer-top{flex-direction:column}.footer-cols{gap:40px;flex-wrap:wrap}
}
@media(max-width:640px){
  .hero h1{font-size:36px}.hero-stats{gap:20px;flex-wrap:wrap}
  .cat-grid,.prod-grid{grid-template-columns:1fr}
  #cta{padding:56px 24px}#cta h2{font-size:32px}
  .hero-visual{height:360px}
}
</style>
</head>
<body>
@php
    $emojiFor = function ($nama) {
        $n = \Illuminate\Support\Str::lower($nama ?? '');
        if (str_contains($n, 'jeans') || str_contains($n, 'celana')) return '👖';
        if (str_contains($n, 'tas') || str_contains($n, 'aksesori')) return '👜';
        if (str_contains($n, 'outer') || str_contains($n, 'jaket') || str_contains($n, 'hoodie') || str_contains($n, 'cardigan')) return '🧥';
        if (str_contains($n, 'kemeja') || str_contains($n, 'blouse')) return '👔';
        if (str_contains($n, 'bahan') || str_contains($n, 'kain') || str_contains($n, 'linen') || str_contains($n, 'katun')) return '🧵';
        return '👕';
    };
    $catBg = ['#EDE7DF','#E6ECE8','#ECE6E0','#E8E4DE','#EAE5DD','#EFEAE2'];
    $catDesc = [
        'Atasan' => 'Kemeja, kaos, blouse',
        'Celana' => 'Jeans, chino, kulot',
        'Outer' => 'Jaket, cardigan, vest',
        'Bahan Kain' => 'Linen, katun, rayon',
        'Aksesori' => 'Tas, topi, scarf',
    ];
    $dashUrl = auth()->check()
        ? match (auth()->user()->role) {
            'staff' => route('staff.dashboard'),
            'admin' => route('admin.dashboard'),
            default => route('toko.index'),
        }
        : null;
@endphp

<header id="top">
  <div class="wrap nav">
    <a href="#home" class="logo">@include('layouts.lamamora-logo', ['height' => 38])<span>La Mamora</span></a>
    <ul class="menu" id="menu">
      <li><a class="link" href="#home" data-s="home">Beranda</a></li>
      <li><a class="link" href="#koleksi" data-s="koleksi">Koleksi</a></li>
      <li>
        <button class="link" data-s="kategori" aria-haspopup="true">Kategori</button>
        <div class="drop">
          @foreach($categories as $cat)
            <a href="{{ route('toko.index', ['kategori' => [$cat->name]]) }}">{{ $cat->name }}</a>
          @endforeach
        </div>
      </li>
      <li><a class="link" href="#kontak" data-s="kontak">Kontak</a></li>
      <li class="m-auth">
        @guest
          <button class="btn dark sm" data-auth="login">Masuk</button>
          <button class="btn line sm" data-auth="register">Daftar</button>
        @else
          <a class="btn dark sm" href="{{ $dashUrl }}">Dashboard</a>
        @endguest
      </li>
    </ul>
    <div class="auth">
      @guest
        <button class="btn line sm" data-auth="login">Masuk</button>
        <button class="btn dark sm" data-auth="register">Daftar</button>
      @else
        @if($isPelanggan)
          <a class="btn line sm cart-link" href="{{ route('toko.cart') }}">Keranjang @if(($cartCount ?? 0) > 0)<span class="cart-badge">{{ $cartCount }}</span>@endif</a>
        @endif
        <a class="btn dark sm" href="{{ $dashUrl }}">Dashboard</a>
      @endguest
    </div>
    <button class="burger" id="burger" aria-label="Buka menu">☰</button>
  </div>
</header>

<main>
<section id="home">
  <div class="wrap hero">
    <div>
      <div class="eyebrow">Koleksi Baru 2026</div>
      <h1>Pakaian sehari-hari dengan karakter yang tenang.</h1>
      <p class="hero-desc">La Mamora menghadirkan pilihan atasan, celana, outer, bahan kain, dan aksesori yang dikurasi untuk gaya bersih, nyaman, dan mudah dipadukan.</p>
      <div class="hero-actions">
        <a href="{{ route('toko.index') }}" class="btn dark">Jelajahi Katalog</a>
        <a href="#kategori" class="btn line">Lihat Kategori</a>
      </div>
      <div class="hero-stats">
        <div><b>{{ $stats['produk'] }}+</b><span>Produk terkurasi</span></div>
        <div><b>{{ $stats['kategori'] }}</b><span>Kategori utama</span></div>
        <div><b>4.9</b><span>Rating pelanggan</span></div>
      </div>
    </div>
    <div class="hero-visual" aria-hidden="true">
      @php $heroProduct = $products->first(fn($p) => $p->image_url) ?? $products->first(); @endphp
      @if($heroProduct && $heroProduct->image_url)
        <img class="hero-img" src="{{ $heroProduct->image_url }}" alt="{{ $heroProduct->name }}">
      @else
        <div class="placeholder-art">👔</div>
      @endif
      <div class="hero-overlay">
        <div class="dot"></div>
        <div><b>Kualitas terpilih</b><span>Material nyaman untuk dipakai setiap hari</span></div>
      </div>
    </div>
  </div>
</section>

<section id="kategori" class="sec">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <div class="ey">Belanja berdasarkan kategori</div>
        <h2>Temukan yang kamu cari</h2>
      </div>
      <a href="{{ route('toko.index') }}" class="link">Lihat semua kategori →</a>
    </div>
    <div class="cat-grid">
      @foreach($categories->take(5) as $i => $cat)
        @php $bg = $catBg[$i % count($catBg)]; $desc = $catDesc[$cat->name] ?? 'Koleksi pilihan La Mamora'; @endphp
        <a class="cat-card" href="{{ route('toko.index', ['kategori' => [$cat->name]]) }}">
          <div class="im" style="background:{{ $bg }}">{{ $emojiFor($cat->name) }}</div>
          <h3>{{ $cat->name }}</h3>
          <p>{{ $desc }}</p>
        </a>
      @endforeach
    </div>
  </div>
</section>

<section id="koleksi" class="sec">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <div class="ey">Pilihan favorit</div>
        <h2>Produk yang paling dicari</h2>
      </div>
      <a href="{{ route('toko.index') }}" class="link">Lihat semua produk →</a>
    </div>
    <div class="prod-grid">
      @forelse($products->take(4) as $product)
        @php $kategori = $product->category->name ?? ''; @endphp
        <article class="p-card">
          <div class="p-img" style="background:{{ $catBg[$loop->index % count($catBg)] }}">
            @if($product->image_url)
              <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy">
            @else
              <span>{{ $emojiFor($kategori) }}</span>
            @endif
            @if((int) $product->stock <= 0)<span class="p-tag out">Stok Habis</span>@endif
          </div>
          <div class="p-body">
            <div class="p-cat">{{ $kategori ?: 'Koleksi' }}</div>
            <h3><a href="{{ route('toko.show', $product->id) }}">{{ $product->name }}</a></h3>
            <div class="p-foot">
              <span class="p-price">Rp {{ number_format($product->price, 0, ',', '.') }}</span>
              @guest
                <form action="{{ route('toko.cart.intent', $product->id) }}" method="POST" style="display:inline">
                  @csrf
                  <input type="hidden" name="quantity" value="1">
                  <input type="hidden" name="return_to" value="{{ url()->current() }}">
                  <button class="p-add" type="submit" @if($product->stock < 1) disabled @endif>+ Keranjang</button>
                </form>
              @elseif($isPelanggan)
                <form action="{{ route('toko.cart.add', $product->id) }}" method="POST" style="display:inline">
                  @csrf
                  <input type="hidden" name="quantity" value="1">
                  <button class="p-add" type="submit" @if($product->stock < 1) disabled @endif>+ Keranjang</button>
                </form>
              @else
                <a class="p-add" href="{{ route('toko.show', $product->id) }}">Lihat</a>
              @endguest
            </div>
          </div>
        </article>
      @empty
        <div class="empty-note">Belum ada produk. Silakan kembali lagi nanti.</div>
      @endforelse
    </div>
  </div>
</section>

@if($isPelanggan)
<section id="rekomendasi" class="sec">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <div class="ey">Untuk kamu</div>
        <h2>Rekomendasi pilihan</h2>
        <p>Dipilih dari riwayat belanja dan kategori yang sering kamu lihat.</p>
      </div>
    </div>
    <div class="rec-note"><span>✦</span><span><b>Rekomendasi personal</b> berdasarkan aktivitas belanjamu.</span></div>
    <div class="prod-grid">
      @forelse($recommended->take(4) as $item)
        @php $recProduct = $item['product']; $kategori = $recProduct->category->name ?? ''; @endphp
        <article class="p-card">
          <div class="p-img" style="background:{{ $catBg[$loop->index % count($catBg)] }}">
            @if($recProduct->image_url)
              <img src="{{ $recProduct->image_url }}" alt="{{ $recProduct->name }}" loading="lazy">
            @else
              <span>{{ $emojiFor($kategori) }}</span>
            @endif
            <span class="p-tag">Rekomendasi</span>
          </div>
          <div class="p-body">
            <div class="p-cat">{{ $kategori ?: 'Koleksi' }}</div>
            <h3><a href="{{ route('toko.show', $recProduct->id) }}">{{ $recProduct->name }}</a></h3>
            <div class="p-foot">
              <span class="p-price">Rp {{ number_format($recProduct->price, 0, ',', '.') }}</span>
              <form action="{{ route('toko.cart.add', $recProduct->id) }}" method="POST" style="display:inline">
                @csrf
                <input type="hidden" name="quantity" value="1">
                <button class="p-add" type="submit" @if($recProduct->stock < 1) disabled @endif>+ Keranjang</button>
              </form>
            </div>
            @if(!empty($item['reasons']))
            <div class="rec-why">@foreach($item['reasons'] as $reason)<span>{{ $reason }}</span>@endforeach</div>
            @endif
          </div>
        </article>
      @empty
        <div class="empty-note">Belum ada rekomendasi. Produk tersedia akan muncul di sini.</div>
      @endforelse
    </div>
  </div>
</section>
@endif

<section id="terlaris" class="sec">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <div class="ey">Paling diminati</div>
        <h2>Produk terlaris</h2>
        <p>Pilihan yang paling banyak dibeli pelanggan La Mamora.</p>
      </div>
    </div>
    <div class="prod-grid">
      @forelse($bestSelling->take(4) as $item)
        @php $bestProduct = $item['product']; $kategori = $bestProduct->category->name ?? ''; @endphp
        <article class="p-card">
          <div class="p-img" style="background:{{ $catBg[$loop->index % count($catBg)] }}">
            @if($bestProduct->image_url)
              <img src="{{ $bestProduct->image_url }}" alt="{{ $bestProduct->name }}" loading="lazy">
            @else
              <span>{{ $emojiFor($kategori) }}</span>
            @endif
            <span class="p-tag">Terlaris</span>
          </div>
          <div class="p-body">
            <div class="p-cat">{{ $kategori ?: 'Koleksi' }}</div>
            <h3><a href="{{ route('toko.show', $bestProduct->id) }}">{{ $bestProduct->name }}</a></h3>
            <div class="p-foot">
              <span class="p-price">Rp {{ number_format($bestProduct->price, 0, ',', '.') }}</span>
              @guest
                <form action="{{ route('toko.cart.intent', $bestProduct->id) }}" method="POST" style="display:inline">
                  @csrf
                  <input type="hidden" name="quantity" value="1">
                  <input type="hidden" name="return_to" value="{{ url()->current() }}">
                  <button class="p-add" type="submit" @if($bestProduct->stock < 1) disabled @endif>+ Keranjang</button>
                </form>
              @elseif($isPelanggan)
                <form action="{{ route('toko.cart.add', $bestProduct->id) }}" method="POST" style="display:inline">
                  @csrf
                  <input type="hidden" name="quantity" value="1">
                  <button class="p-add" type="submit" @if($bestProduct->stock < 1) disabled @endif>+ Keranjang</button>
                </form>
              @else
                <a class="p-add" href="{{ route('toko.show', $bestProduct->id) }}">Lihat</a>
              @endguest
            </div>
            <div class="rec-why"><span>{{ $item['sold'] }} pcs terjual</span></div>
          </div>
        </article>
      @empty
        <div class="empty-note">Belum ada data penjualan. Produk terlaris akan muncul di sini.</div>
      @endforelse
    </div>
  </div>
</section>

<section id="nilai" class="sec">
  <div class="wrap">
    <div class="value-grid">
      <div class="value-card">
        <div class="value-icon" style="background:#EDE7DF;color:#7A6248">✦</div>
        <h3>Kualitas terkurasi</h3>
        <p>Setiap produk dipilih dengan standar material dan jahitan yang nyaman dipakai.</p>
      </div>
      <div class="value-card">
        <div class="value-icon" style="background:#E6ECE8;color:#5E7465">↺</div>
        <h3>Belanja mudah</h3>
        <p>Alur belanja sederhana dari katalog, keranjang, hingga pembayaran yang jelas.</p>
      </div>
      <div class="value-card">
        <div class="value-icon" style="background:#ECE6E0;color:#7A6248">♡</div>
        <h3>Layanan ramah</h3>
        <p>Tim kami siap membantu pertanyaan soal produk, ukuran, dan pesanan kamu.</p>
      </div>
    </div>
  </div>
</section>

<section id="cta">
  <div class="wrap">
    <h2>Siap memperbarui gaya harianmu?</h2>
    <p>Jelajahi koleksi La Mamora dan temukan pakaian yang nyaman, rapi, dan mudah dipadukan.</p>
    <a href="{{ route('toko.index') }}" class="btn soft">Belanja Sekarang</a>
  </div>
</section>

<section id="kontak" class="sec" style="background:#fff">
  <div class="wrap">
    <div class="sec-head">
      <div>
        <div class="ey">Kontak</div>
        <h2>Kami siap membantu</h2>
        <p>Punya pertanyaan soal produk, ukuran, atau pesanan? Hubungi tim La Mamora.</p>
      </div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:20px">
      <div class="value-card"><div class="value-icon" style="background:#EDE7DF;color:#7A6248">✉</div><h3>Email</h3><p>halo@lamamora.id</p></div>
      <div class="value-card"><div class="value-icon" style="background:#E6ECE8;color:#5E7465">☎</div><h3>Telepon</h3><p>+62 812-0000-0000</p></div>
      <div class="value-card"><div class="value-icon" style="background:#ECE6E0;color:#7A6248">⌂</div><h3>Lokasi</h3><p>Yogyakarta, Indonesia</p></div>
    </div>
  </div>
</section>
</main>

<footer>
  <div class="wrap">
    <div class="footer-top">
      <div class="footer-brand">
        <div class="logo">@include('layouts.lamamora-logo', ['height' => 34])<span>La Mamora</span></div>
        <p>Pakaian sehari-hari dengan karakter tenang, rapi, dan nyaman dipakai.</p>
      </div>
      <div class="footer-cols">
        <div class="footer-col">
          <h4>Belanja</h4>
          <a href="{{ route('toko.index') }}">Katalog</a>
          <a href="#kategori">Kategori</a>
          @auth
            @if($isPelanggan)<a href="{{ route('toko.favorit') }}">Favorit</a>@endif
            <a href="{{ route('toko.pesanan') }}">Pesanan</a>
          @endauth
        </div>
        <div class="footer-col">
          <h4>Bantuan</h4>
          <a href="#kontak">Kontak</a>
          <span>Pengiriman</span>
          <span>Pengembalian</span>
          <span>FAQ</span>
        </div>
      </div>
    </div>
    <div class="footer-line"></div>
    <div class="footer-copy">© 2026 La Mamora. Semua hak dilindungi.</div>
  </div>
</footer>

<dialog id="dlg">
  <button class="close" id="close" aria-label="Tutup">✕</button>
  <div class="seg"><button data-tab="login" class="on">Login</button><button data-tab="register">Register</button></div>
  <form id="authForm" method="POST" action="{{ route('login') }}">
    @csrf
    <input type="hidden" name="_tab" id="tabField" value="login">
    <label id="nameF" hidden>Nama
      <input name="name" placeholder="Nama lengkap" value="{{ old('name') }}" @error('name') class="err" @enderror>
      @error('name')<span class="field-err">{{ $message }}</span>@enderror
    </label>
    <label>Email
      <input type="email" name="email" required placeholder="nama@email.com" value="{{ old('email') }}" @error('email') class="err" @enderror>
      @error('email')<span class="field-err">{{ $message }}</span>@enderror
    </label>
    <label>Password
      <input type="password" name="password" minlength="6" required placeholder="Minimal 6 karakter" autocomplete="current-password" @error('password') class="err" @enderror>
      @error('password')<span class="field-err">{{ $message }}</span>@enderror
    </label>
    <label id="confF" hidden>Konfirmasi Password
      <input type="password" name="password_confirmation" minlength="6" placeholder="Ulangi password" autocomplete="new-password">
    </label>
    <button class="btn dark" type="submit" id="submitBtn" style="width:100%;justify-content:center">Login</button>
    <div class="msg" id="msg"></div>
    <div id="demoLoginWrap">
      @if(config('demo.enabled'))
        <div class="lm-demo-sep"><span>atau</span></div>
      @endif
      @include('partials.demo-login-panel', ['compact' => true])
    </div>
  </form>
</dialog>
<div class="toast" id="toast"></div>

<script>
const $=s=>document.querySelector(s), $$=s=>[...document.querySelectorAll(s)];
function toast(t){const el=$("#toast");el.textContent=t;el.classList.add("show");clearTimeout(toast.t);toast.t=setTimeout(()=>el.classList.remove("show"),2600)}
const links=$$(".menu [data-s]");
const spy=new IntersectionObserver(es=>es.forEach(en=>{if(en.isIntersecting)links.forEach(l=>l.classList.toggle("active",l.dataset.s===en.target.id));}),{rootMargin:"-45% 0px -50% 0px"});
["home","kategori","koleksi","rekomendasi","terlaris","nilai","cta","kontak"].forEach(id=>{const el=document.getElementById(id);if(el)spy.observe(el)});
addEventListener("scroll",()=>$("#top").classList.toggle("scrolled",scrollY>10),{passive:true});
$("#burger").addEventListener("click",()=>$("#menu").classList.toggle("open"));
$$(".menu a.link").forEach(a=>a.addEventListener("click",()=>$("#menu").classList.remove("open")));
$$(".drop a").forEach(a=>a.addEventListener("click",()=>$("#menu").classList.remove("open")));
const dlg=$("#dlg");
function setTab(t){
  $$(".seg button").forEach(b=>b.classList.toggle("on",b.dataset.tab===t));
  const reg=t==="register";
  $("#nameF").hidden=!reg; $("#nameF input").required=reg;
  $("#confF").hidden=!reg; $("#confF input").required=reg;
  $("#submitBtn").textContent=reg?"Buat akun":"Login";
  $("#authForm").action=reg?"{{ route('register') }}":"{{ route('login') }}";
  $("#tabField").value=t; $("#msg").textContent="";
  const demoWrap=$("#demoLoginWrap"); if(demoWrap) demoWrap.hidden=reg;
}
$$("[data-auth]").forEach(b=>b.addEventListener("click",()=>{setTab(b.dataset.auth); if(dlg && !dlg.open) dlg.showModal(); $("#menu").classList.remove("open");}));
$$(".seg button").forEach(b=>b.addEventListener("click",()=>setTab(b.dataset.tab)));
$("#close").addEventListener("click",()=>dlg.close());
dlg.addEventListener("click",e=>{if(e.target===dlg)dlg.close()});
setTab(@json(old('_tab', 'login')));
@if($errors->any()) if(dlg && !dlg.open) dlg.showModal(); @endif
@if(session('success')) toast(@json(session('success'))); @endif
</script>
</body>
</html>
