@extends('layouts.app', [
    'title' => 'Dashboard Eksekutif (ES)',
    'sidebar' => true,
    'activeRoute' => 'es',
    'dashboardRoute' => 'admin.dashboard',
])

@php
    $kpiCards = [
        ['key' => 'revenue', 'label' => 'Omzet', 'drill' => 'revenue'],
        ['key' => 'transactions', 'label' => 'Transaksi Selesai', 'drill' => 'transactions'],
        ['key' => 'avg_order_value', 'label' => 'Rata-rata Nilai', 'drill' => 'revenue'],
        ['key' => 'cancellation_rate', 'label' => 'Pembatalan', 'drill' => 'cancelled_orders'],
        ['key' => 'critical_stock', 'label' => 'Stok Kritis', 'drill' => 'stock'],
        ['key' => 'pending_restock', 'label' => 'Restock Pending', 'drill' => 'stock'],
        ['key' => 'gross_profit', 'label' => 'Laba Kotor (Est.)', 'drill' => 'revenue'],
        ['key' => 'gross_margin', 'label' => 'Margin Kotor (Est.)', 'drill' => 'revenue'],
    ];
@endphp

@section('content')
<div id="esDashboard"
     data-es-base="{{ url('/admin/es/data') }}"
     data-es-target-url="{{ route('admin.es.target.store') }}"
     data-drilldown-base="{{ url('/admin/es/drilldown') }}"
     data-eis-url="{{ route('admin.eis') }}"
     data-eis-summary-url="{{ route('admin.eis.data', 'summary') }}"
     data-eis-exception-url="{{ route('admin.eis.data', 'exceptions') }}"
     data-eis-detail-template="{{ route('admin.eis.detail', ['employee' => '__ID__']) }}">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-1"><i class="bi bi-speedometer2 me-2"></i>Dashboard Eksekutif</h3>
            <p class="text-muted mb-0 small">Ringkasan TPS, OAS, KMS, MIS, DSS, dan ES. Omzet &amp; KPI penjualan hanya menghitung transaksi berstatus <strong>Selesai (completed)</strong>.</p>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap" id="esFilter">
            <div class="btn-group btn-group-sm" role="group" aria-label="Periode">
                <button type="button" class="btn btn-outline-primary" data-preset="7">7 hari</button>
                <button type="button" class="btn btn-primary" data-preset="30">30 hari</button>
                <button type="button" class="btn btn-outline-primary" data-preset="90">90 hari</button>
                <button type="button" class="btn btn-outline-primary" data-preset="bulan_ini">Bulan ini</button>
            </div>
            <input type="date" class="form-control form-control-sm" id="esFrom" aria-label="Dari tanggal">
            <input type="date" class="form-control form-control-sm" id="esTo" aria-label="Sampai tanggal">
            <button type="button" class="btn btn-sm btn-secondary" id="esApplyCustom">Terapkan</button>
            <span class="small text-muted" id="esPeriodLabel"></span>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success py-2">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger py-2">
            <strong>Periksa isian faktor eksternal:</strong>
            <ul class="mb-0 mt-1 small">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div id="esAlerts" class="mb-3"></div>

    <div class="row g-3 mb-3" id="esKpis">
        @foreach($kpiCards as $card)
            <div class="col-6 col-lg-4 col-xxl-2">
                <div class="card es-kpi h-100 border-0 shadow-sm">
                    <div class="card-body py-3">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <span class="es-kpi-label">{{ $card['label'] }}</span>
                            <a class="small es-kpi-drill" data-drill="{{ $card['drill'] }}" href="{{ route('admin.es.drilldown', ['type' => $card['drill']]) }}">Rincian</a>
                        </div>
                        <div class="es-kpi-value" data-kpi="{{ $card['key'] }}">-</div>
                        <div class="es-kpi-target small text-muted" data-target="{{ $card['key'] }}"></div>
                        <div class="mt-1" data-status="{{ $card['key'] }}"></div>
                        <div class="es-kpi-delta small" data-delta="{{ $card['key'] }}"></div>
                        <div class="es-kpi-note small text-muted" data-note="{{ $card['key'] }}"></div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body py-2 d-flex flex-wrap gap-3 align-items-center small">
            <span><i class="bi bi-hourglass-split me-1"></i>Antrean menunggu konfirmasi: <strong id="esPendingOrders">-</strong></span>
            <span><i class="bi bi-exclamation-triangle me-1"></i>Menunggu &gt; 24 jam: <strong id="esPendingOver">-</strong></span>
            <a class="small ms-auto" id="esPendingLink" href="{{ route('admin.es.drilldown', ['type' => 'pending_orders']) }}">Lihat rincian antrean</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-7">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span>Tren Omzet</span>
                    <span class="small text-muted" data-granularity="revenue-trend"></span>
                </div>
                <div class="card-body">
                    <div class="es-chart-state small text-muted" data-state="revenue-trend">Memuat...</div>
                    <canvas id="chRevenueTrend" height="110"></canvas>
                    <div class="es-factor-legend mt-2" data-factor-legend="revenue-trend"></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-5">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-semibold">Target KPI Bulan Ini</div>
                <div class="card-body" id="esTargetCard"><div class="small text-muted">Memuat...</div></div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-7">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span>Tren Jumlah Transaksi Selesai</span>
                    <span class="small text-muted" data-granularity="transaction-trend"></span>
                </div>
                <div class="card-body">
                    <div class="es-chart-state small text-muted" data-state="transaction-trend">Memuat...</div>
                    <canvas id="chTransactionTrend" height="110"></canvas>
                    <div class="es-factor-legend mt-2" data-factor-legend="transaction-trend"></div>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-5">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-semibold">Faktor yang Sedang Berlaku</div>
                <div class="card-body" id="esActiveFactors"><div class="small text-muted">Memuat...</div></div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-6"><div class="card shadow-sm border-0"><div class="card-header bg-white fw-semibold">Penjualan per Kategori (TPS)</div><div class="card-body"><div class="es-chart-state small text-muted" data-state="sales-by-category">Memuat...</div><canvas id="chSalesCategory" height="140"></canvas></div></div></div>
        <div class="col-12 col-md-6"><div class="card shadow-sm border-0"><div class="card-header bg-white fw-semibold">5 Produk Terlaris (TPS)</div><div class="card-body"><div class="es-chart-state small text-muted" data-state="top-products">Memuat...</div><canvas id="chTopProducts" height="140"></canvas></div></div></div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4"><div class="card shadow-sm border-0"><div class="card-header bg-white fw-semibold">Metode Pembayaran (TPS)</div><div class="card-body"><div class="es-chart-state small text-muted" data-state="payment-methods">Memuat...</div><canvas id="chPayment" height="180"></canvas></div></div></div>
        <div class="col-12 col-md-4"><div class="card shadow-sm border-0"><div class="card-header bg-white fw-semibold">Status Transaksi</div><div class="card-body"><div class="es-chart-state small text-muted" data-state="order-status">Memuat...</div><canvas id="chOrderStatus" height="180"></canvas></div></div></div>
        <div class="col-12 col-md-4"><div class="card shadow-sm border-0"><div class="card-header bg-white fw-semibold">Skor V Ranking Supplier (DSS SAW)</div><div class="card-body"><div class="es-chart-state small text-muted" data-state="supplier-ranking">Memuat...</div><canvas id="chSupplier" height="180"></canvas><div class="es-supplier-summary mt-2" id="esSupplierSummary"></div></div></div></div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-12"><div class="card shadow-sm border-0"><div class="card-header bg-white fw-semibold">Stok vs Reorder Point (OAS)</div><div class="card-body"><div class="es-chart-state small text-muted" data-state="stock-vs-reorder">Memuat...</div><canvas id="chStock" height="90"></canvas></div></div></div>
    </div>

    <div class="card shadow-sm border-0 mb-3"><div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center"><span>EIS Kinerja Staf</span><a href="{{ route('admin.eis') }}" class="small">Buka EIS</a></div><div class="card-body" id="esEisPanel"><div class="small text-muted">Memuat...</div></div></div>

    <div class="card shadow-sm border-0 mb-3"><div class="card-header bg-white fw-semibold">Integrasi Sistem</div><div class="card-body">
        <div class="d-flex flex-wrap gap-2 mb-3 align-items-center" id="esFlow"></div>
        <div class="row g-3" id="esIntegration"></div>
    </div></div>

    <div class="card shadow-sm border-0 mb-3" id="faktor-eksternal">
        <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
            <span>Faktor Eksternal</span>
            <span class="small text-muted">Musim, libur, promo, tren pasar</span>
        </div>
        <div class="card-body">
            <p class="small text-muted">Faktor eksternal ditampilkan sebagai penanda pada grafik tren dan daftar “faktor yang sedang berlaku”. Hanya Manager yang dapat menambah, mengubah, atau menghapus.</p>

            <form method="POST" action="{{ route('admin.es.factors.store') }}" class="row g-2 align-items-end mb-4">
                @csrf
                <div class="col-12 col-md-3">
                    <label class="form-label small mb-1" for="factorName">Nama faktor</label>
                    <input id="factorName" name="name" class="form-control form-control-sm" value="{{ old('name') }}" maxlength="120" required placeholder="Contoh: Ramadan 2026">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="factorCategory">Kategori</label>
                    <select id="factorCategory" name="category" class="form-select form-select-sm" required>
                        @foreach($factorCategories as $value => $label)
                            <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="factorStart">Mulai</label>
                    <input id="factorStart" type="date" name="start_date" class="form-control form-control-sm" value="{{ old('start_date') }}" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="factorEnd">Selesai</label>
                    <input id="factorEnd" type="date" name="end_date" class="form-control form-control-sm" value="{{ old('end_date') }}" required>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="factorImpact">Dampak</label>
                    <select id="factorImpact" name="impact" class="form-select form-select-sm" required>
                        @foreach($factorImpacts as $value => $label)
                            <option value="{{ $value }}" @selected(old('impact', 'neutral') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-1">
                    <button class="btn btn-sm btn-primary w-100" type="submit">Tambah</button>
                </div>
                <div class="col-12">
                    <input name="description" class="form-control form-control-sm" value="{{ old('description') }}" maxlength="1000" placeholder="Keterangan singkat (opsional)">
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0 es-factor-table">
                    <thead>
                        <tr>
                            <th>Faktor</th>
                            <th>Kategori</th>
                            <th>Rentang</th>
                            <th>Dampak</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($factors as $factor)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $factor->name }}</div>
                                    @if($factor->description)
                                        <div class="small text-muted">{{ $factor->description }}</div>
                                    @endif
                                </td>
                                <td class="small">{{ $factor->categoryLabel() }}</td>
                                <td class="small">{{ $factor->start_date?->format('d/m/Y') }} &ndash; {{ $factor->end_date?->format('d/m/Y') }}</td>
                                <td><span class="lm-badge lm-badge--{{ $factor->impact === 'positive' ? 'safe' : ($factor->impact === 'negative' ? 'danger' : 'info') }}">{{ $factor->impactLabel() }}</span></td>
                                <td class="text-end">
                                    <details class="es-factor-edit d-inline-block text-start">
                                        <summary class="btn btn-sm btn-outline-secondary">Ubah</summary>
                                        <form method="POST" action="{{ route('admin.es.factors.update', $factor) }}" class="row g-2 mt-2 es-factor-edit-form">
                                            @csrf
                                            @method('PUT')
                                            <div class="col-12"><input name="name" class="form-control form-control-sm" value="{{ $factor->name }}" maxlength="120" required></div>
                                            <div class="col-6">
                                                <select name="category" class="form-select form-select-sm" required>
                                                    @foreach($factorCategories as $value => $label)
                                                        <option value="{{ $value }}" @selected($factor->category === $value)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-6">
                                                <select name="impact" class="form-select form-select-sm" required>
                                                    @foreach($factorImpacts as $value => $label)
                                                        <option value="{{ $value }}" @selected($factor->impact === $value)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-6"><input type="date" name="start_date" class="form-control form-control-sm" value="{{ $factor->start_date?->toDateString() }}" required></div>
                                            <div class="col-6"><input type="date" name="end_date" class="form-control form-control-sm" value="{{ $factor->end_date?->toDateString() }}" required></div>
                                            <div class="col-12"><input name="description" class="form-control form-control-sm" value="{{ $factor->description }}" maxlength="1000" placeholder="Keterangan"></div>
                                            <div class="col-12 d-flex gap-2">
                                                <button class="btn btn-sm btn-primary" type="submit">Simpan</button>
                                            </div>
                                        </form>
                                        <form method="POST" action="{{ route('admin.es.factors.destroy', $factor) }}" class="mt-1">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted small">Belum ada faktor eksternal. Tambahkan musim/libur/promo yang memengaruhi penjualan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
(function(){
  const root = document.getElementById('esDashboard');
  if(!root) return;
  const base = root.dataset.esBase;
  const drillBase = root.dataset.drilldownBase;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  let range = {preset:'30'};
  const charts = {};
  function token(name, fallback){ return getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback; }
  function colors(){ return [token('--lm-chart-1','#2563eb'),token('--lm-chart-2','#16a34a'),token('--lm-chart-3','#f59e0b'),token('--lm-chart-4','#ef4444'),token('--lm-chart-5','#8b5cf6')]; }
  function applyChartTheme(){ if(typeof Chart==='undefined') return; Chart.defaults.color=token('--lm-muted','#64748b'); Chart.defaults.borderColor=token('--lm-border','#e2e8f0'); }
  function qs(extra){ const p=new URLSearchParams(range); if(extra) Object.entries(extra).forEach(([k,v])=>p.set(k,v)); return p.toString(); }
  function esc(value){ return String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch])); }
  function fmtMoney(v){ return 'Rp '+Number(v||0).toLocaleString('id-ID'); }
  function fmtNum(v, digits){ return Number(v||0).toLocaleString('id-ID',{maximumFractionDigits:digits==null?2:digits}); }
  function fmtValue(card){ if(!card) return '-'; if(card.format==='currency') return fmtMoney(card.value); if(card.format==='percent') return fmtNum(card.value)+'%'; return fmtNum(card.value,0); }
  function fmtTarget(card){ if(!card) return '-'; if(card.format==='currency') return fmtMoney(card.target); if(card.format==='percent') return fmtNum(card.target)+'%'; return fmtNum(card.target,0); }
  async function get(path){ const r=await fetch(base+'/'+path+'?'+qs(),{headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}}); if(!r.ok){ let m='Gagal memuat data'; try{m=(await r.json()).message||m;}catch(e){} throw new Error(m);} return r.json(); }
  function setState(name,msg,show){ const el=document.querySelector('[data-state="'+name+'"]'); if(el){el.textContent=msg||''; el.style.display=show===false?'none':'block'; if(msg==='' ) el.style.display='none';} }
  function drillUrl(type, params){ const p=new URLSearchParams(params||{}); return drillBase+'/'+type+(p.toString()?'?'+p.toString():''); }
  function updateDrillLinks(){ document.querySelectorAll('#esKpis [data-drill]').forEach(a=>{ a.href=drillUrl(a.dataset.drill, range); }); const pending=document.getElementById('esPendingLink'); if(pending) pending.href=drillUrl('pending_orders', range); }

  function factorMarkerPlugin(data){
    const factors = data.meta?.factors || [];
    const buckets = data.meta?.buckets || [];
    if(!factors.length || !buckets.length) return null;
    return {
      id:'lmFactorMarkers',
      afterDraw(chart){
        if(!chart.chartArea || !chart.scales.x) return;
        const ctx=chart.ctx, area=chart.chartArea;
        factors.forEach(f=>{
          let idx = buckets.findIndex(b=> f.start_date >= b.from && f.start_date <= b.to);
          if(idx < 0) idx = buckets.findIndex(b=> f.end_date >= b.from && f.end_date <= b.to);
          if(idx < 0) return;
          const x=chart.scales.x.getPixelForValue(idx);
          const color = f.impact==='negative' ? '#ef4444' : (f.impact==='positive' ? '#16a34a' : '#64748b');
          ctx.save();
          ctx.strokeStyle=color; ctx.lineWidth=1.5; ctx.setLineDash([4,4]);
          ctx.beginPath(); ctx.moveTo(x, area.top); ctx.lineTo(x, area.bottom); ctx.stroke();
          ctx.setLineDash([]); ctx.fillStyle=color; ctx.font='10px Inter, sans-serif';
          ctx.fillText(String(f.name).slice(0,18), x+3, area.top+10);
          ctx.restore();
        });
      }
    };
  }

  function renderChart(id,name,type,data,opts){
    const ctx=document.getElementById(id); if(!ctx||typeof Chart==='undefined') return;
    applyChartTheme();
    const c=colors(); const empty=!data.labels||data.labels.length===0;
    const legend=document.querySelector('[data-factor-legend="'+name+'"]');
    if(legend){
      legend.innerHTML=(data.meta?.factors||[]).map(f=>'<span class="lm-badge lm-badge--'+(f.impact==='negative'?'danger':f.impact==='positive'?'safe':'info')+' me-1 mb-1" title="'+esc(f.start_date)+' s/d '+esc(f.end_date)+'">'+esc(f.name)+'</span>').join('');
    }
    const gran=document.querySelector('[data-granularity="'+name+'"]'); if(gran) gran.textContent=data.meta?.granularity||'';
    if(empty){ setState(name, data.meta?.message||'Tidak ada data pada periode ini', true); if(charts[id]){charts[id].destroy(); delete charts[id];} return; }
    setState(name,'',false);
    if(charts[id]) charts[id].destroy();
    const isPie=type==='pie'||type==='doughnut';
    const ds=(data.datasets||[]).map((d,i)=>{const bg=isPie?(data.labels||[]).map((_,idx)=>c[idx%c.length]):c[i%c.length];return Object.assign({borderWidth:1,backgroundColor:bg,borderColor:bg}, d, type==='line'?{fill:false,tension:.25,pointRadius:2}:{});});
    const config={type,data:{labels:data.labels,datasets:ds},options:Object.assign({responsive:true,maintainAspectRatio:true,plugins:{legend:{display:isPie||ds.length>1}}}, (type==='bar'&&opts?.horizontal)?{indexAxis:'y'}:{})};
    if(type==='line'){
      const plugin=factorMarkerPlugin(data);
      if(plugin) config.plugins=[plugin];
      if(name==='revenue-trend' || name==='transaction-trend'){
        config.options.onClick=(evt,elements)=>{
          if(!elements.length) return;
          const bucket=(data.meta?.buckets||[])[elements[0].index];
          if(bucket) window.location.href=drillUrl(name==='revenue-trend'?'revenue':'transactions',{from:bucket.from,to:bucket.to});
        };
        config.options.onHover=(evt,elements)=>{ evt.native.target.style.cursor=elements.length?'pointer':'default'; };
      }
    }
    charts[id]=new Chart(ctx,config);
  }

  function statusBadge(card){
    if(!card) return '';
    const map={safe:'safe',warning:'warning',danger:'danger',info:'info'};
    return '<span class="lm-badge lm-badge--'+(map[card.status]||'info')+'">'+esc(card.status_label||'Tanpa target')+'</span>';
  }
  function renderKpi(key, card){
    const valueEl=document.querySelector('[data-kpi="'+key+'"]'); if(valueEl) valueEl.textContent=fmtValue(card);
    const targetEl=document.querySelector('[data-target="'+key+'"]');
    if(targetEl){
      if(card && card.target!=null){ targetEl.innerHTML='Target: <strong>'+esc(fmtTarget(card))+'</strong> &middot; capaian '+esc(fmtNum(card.achievement_percent))+'%'; }
      else { targetEl.textContent='Target belum diatur'; }
    }
    const statusEl=document.querySelector('[data-status="'+key+'"]'); if(statusEl) statusEl.innerHTML=statusBadge(card);
    const deltaEl=document.querySelector('[data-delta="'+key+'"]');
    if(deltaEl){
      if(card && card.change_percent!=null && card.previous!=null){
        const up=card.direction==='up'; const flat=card.direction==='flat';
        const cls=flat?'text-muted':(up?'text-success':'text-danger'); const arrow=flat?'&#9654;':(up?'&#9650;':'&#9660;');
        deltaEl.innerHTML='<span class="'+cls+'">'+arrow+' '+esc(fmtNum(Math.abs(card.change_percent)))+'%</span> vs periode sebelumnya';
      } else { deltaEl.textContent=''; }
    }
    const noteEl=document.querySelector('[data-note="'+key+'"]'); if(noteEl) noteEl.textContent=card?.note||'';
  }
  function renderActiveFactors(items){
    const box=document.getElementById('esActiveFactors'); if(!box) return;
    if(!items||!items.length){ box.innerHTML='<div class="small text-muted">Tidak ada faktor eksternal pada periode ini.</div>'; return; }
    box.innerHTML=items.map(f=>{
      const cls=f.impact==='negative'?'danger':f.impact==='positive'?'safe':'info';
      return '<div class="d-flex justify-content-between gap-2 border-bottom py-2"><div><div class="fw-semibold">'+esc(f.name)+' <span class="lm-badge lm-badge--'+cls+'">'+esc(f.impact_label)+'</span></div><div class="small text-muted">'+esc(f.category_label)+' &middot; '+esc(f.start_date)+' s/d '+esc(f.end_date)+'</div></div></div>';
    }).join('');
  }
  function renderSupplierSummary(summary){
    const box=document.getElementById('esSupplierSummary'); if(!box) return;
    const items=(summary&&summary.items)||[];
    if(!items.length){ box.innerHTML='<div class="small text-muted">Belum ada analisis DSS SAW.</div>'; return; }
    box.innerHTML='<div class="small text-muted mb-1">Skor V SAW terbaru:</div>'+items.slice(0,5).map((s,i)=>'<div class="small d-flex justify-content-between gap-2 '+(s.low?'text-danger':'')+'"><span>#'+(s.rank||i+1)+' '+esc(s.label)+'</span><strong>'+Number(s.score).toFixed(4)+'</strong></div>').join('');
  }
  async function loadSummary(){
    const pendingEl=document.getElementById('esPendingOrders'); const overEl=document.getElementById('esPendingOver');
    try{
      const d=await get('summary');
      ['revenue','transactions','avg_order_value','cancellation_rate','critical_stock','pending_restock','gross_profit','gross_margin'].forEach(key=>renderKpi(key,d[key]));
      if(d.top_product){ const el=document.querySelector('[data-kpi="top_product"]'); if(el) el.textContent=d.top_product.name||'-'; }
      if(pendingEl) pendingEl.textContent=d.pending_orders?.value ?? '-';
      if(overEl) overEl.textContent=d.pending_orders?.over_24h ?? '-';
      document.getElementById('esPeriodLabel').textContent=d.period.label;
      renderActiveFactors(d.active_factors);
      renderSupplierSummary(d.supplier_summary);
    }catch(e){ document.querySelectorAll('[data-kpi-wrap],[data-kpi]').forEach(el=>el.textContent='-'); }
  }
  async function loadCharts(){
    const defs=[['revenue-trend','chRevenueTrend','line'],['transaction-trend','chTransactionTrend','line'],['sales-by-category','chSalesCategory','bar'],['top-products','chTopProducts','bar',{horizontal:true}],['payment-methods','chPayment','pie'],['order-status','chOrderStatus','doughnut'],['stock-vs-reorder','chStock','bar'],['supplier-ranking','chSupplier','bar']];
    for(const [name,id,type,opt] of defs){ try{ renderChart(id,name,type,await get('charts/'+name),opt); }catch(e){ setState(name,'Gagal memuat: '+e.message,true); } }
  }
  async function loadAlerts(){ try{ const d=await get('alerts'); const box=document.getElementById('esAlerts');
    if(!d.items||!d.items.length){ box.innerHTML='<div class="alert alert-success py-2 mb-0"><strong>Tidak ada peringatan.</strong> Semua indikator utama dalam batas aman.</div>'; return; }
    box.innerHTML=d.items.map(a=>'<div class="alert alert-'+(a.level==='danger'?'danger':a.level==='warning'?'warning':'info')+' py-2 mb-2 d-flex justify-content-between gap-2 align-items-start"><div><strong>['+esc(a.source)+'] '+esc(a.title)+':</strong> '+esc(a.message)+'</div>'+(a.link?'<a class="small fw-semibold text-nowrap" href="'+esc(a.link)+'">Rincian &rarr;</a>':'')+'</div>').join('');
  }catch(e){ document.getElementById('esAlerts').innerHTML='<div class="alert alert-warning py-2">Gagal memuat peringatan.</div>'; } }
  async function loadIntegration(){ try{ const d=await get('integration'); document.getElementById('esFlow').innerHTML=(d.flow||[]).map((s,i)=>'<span class="badge text-bg-secondary">'+esc(s)+'</span>'+((i<d.flow.length-1)?'<i class="bi bi-arrow-right text-muted"></i>':'')).join('');
    document.getElementById('esIntegration').innerHTML=(d.systems||[]).map(s=>'<div class="col-12 col-md-6 col-xl-4"><div class="border rounded p-3 h-100"><div class="d-flex justify-content-between"><strong>'+esc(s.name)+'</strong><a class="small" href="'+esc(s.link)+'">Buka</a></div><div class="text-muted small mb-2">'+esc(s.desc)+'</div>'+(s.metrics||[]).map(m=>'<div class="small"><span class="text-muted">'+esc(m.label)+':</span> <strong>'+esc(renderMetric(m))+'</strong></div>').join('')+'</div></div>').join('');
  }catch(e){ document.getElementById('esIntegration').innerHTML='<div class="text-danger small">Gagal memuat integrasi.</div>'; } }
  function renderMetric(m){ if(m.format==='currency') return fmtMoney(m.value); if(m.format==='hours') return (m.value==null?'-':m.value+' jam'); if(m.format==='list') return (m.value||[]).join('; '); if(m.format==='map') return Object.entries(m.value||{}).map(([k,v])=>k+': '+v).join(', ')||'-'; return m.value; }
  function progress(label, actual, target, percent, money){
    const pct=percent==null?null:Math.max(0,Math.min(100,percent));
    return '<div class="mb-2"><div class="d-flex justify-content-between small"><span>'+esc(label)+'</span><span>'+(actual==null?'-':(money?fmtMoney(actual):fmtNum(actual,0)))+' / '+(target?((money?fmtMoney(target):fmtNum(target,0))):'-')+'</span></div>'+
      (pct==null?'<div class="small text-muted">Target belum diatur</div>':'<div class="progress" style="height:8px"><div class="progress-bar bg-success" style="width:'+pct+'%"></div></div><div class="small text-muted">Capaian '+fmtNum(percent)+'%</div>')+'</div>';
  }
  async function loadTarget(){ try{ const n=new Date(); const p=n.getFullYear()+'-'+String(n.getMonth()+1).padStart(2,'0'); const r=await fetch(base+'/target?period='+p,{headers:{'Accept':'application/json'}}); const d=await r.json(); const card=document.getElementById('esTargetCard');
    card.innerHTML='<div class="small text-muted mb-2">Periode '+esc(d.period)+'</div>'+
      progress('Omzet',d.actual,d.target,d.percent_raw,true)+
      progress('Transaksi selesai',d.actual_transactions,d.transaction_target,d.transaction_percent,false)+
      progress('Rata-rata nilai transaksi',d.avg_order_value_actual,d.avg_order_value_target,d.avg_order_value_percent,true)+
      '<div class="small mb-2">Pembatalan: <strong>'+fmtNum(d.cancellation_rate)+'%</strong> (batas '+fmtNum(d.max_cancellation_rate)+'%)</div>'+
      '<form class="mt-2" id="esTargetForm">'+
        '<input type="hidden" name="period" value="'+esc(d.period)+'">'+
        '<div class="row g-2">'+
          '<div class="col-6"><input type="number" step="0.01" min="1" name="revenue_target" class="form-control form-control-sm" value="'+esc(d.target||'')+'" placeholder="Target omzet" required></div>'+
          '<div class="col-6"><input type="number" min="0" name="transaction_target" class="form-control form-control-sm" value="'+esc(d.transaction_target||'')+'" placeholder="Target transaksi"></div>'+
          '<div class="col-6"><input type="number" step="0.01" min="0" name="avg_order_value_target" class="form-control form-control-sm" value="'+esc(d.avg_order_value_target||'')+'" placeholder="Target rata-rata"></div>'+
          '<div class="col-6"><input type="number" step="0.01" min="0" max="100" name="max_cancellation_rate" class="form-control form-control-sm" value="'+esc(d.max_cancellation_rate||'')+'" placeholder="Batas pembatalan (%)"></div>'+
          '<div class="col-12"><button class="btn btn-sm btn-primary">Simpan Target</button></div>'+
        '</div>'+
      '</form>';
    document.getElementById('esTargetForm').onsubmit=async (e)=>{ e.preventDefault(); const fd=new FormData(e.target); const res=await fetch(root.dataset.esTargetUrl,{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':csrf},body:fd}); if(res.ok){ loadTarget(); loadSummary(); } else { alert('Gagal menyimpan target.'); } };
  }catch(e){ document.getElementById('esTargetCard').innerHTML='<div class="text-danger small">Gagal memuat target.</div>'; } }
  async function loadEis(){ try{
    const period = new Date().getFullYear()+'-'+String(new Date().getMonth()+1).padStart(2,'0');
    const [summary, exceptions] = await Promise.all([
      fetch(root.dataset.eisSummaryUrl+'?period='+period,{headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json()),
      fetch(root.dataset.eisExceptionUrl+'?period='+period,{headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}}).then(r=>r.json())
    ]);
    const best = summary.best_staff;
    const rows = (exceptions.rows||[]).filter(row=>!row.resolved_at).slice(0,5);
    let html = '<div class="small mb-2">Staf terbaik: <strong>'+esc(best?.name||'-')+'</strong>'+(best?.score!=null?' (Q='+Number(best.score).toFixed(4)+')':'')+'</div>';
    html += rows.length ? '<div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Staf</th><th>Jenis</th><th>Pesan</th></tr></thead><tbody>'+rows.map(row=>'<tr><td>'+esc(row.employee?.name||'-')+'</td><td>'+esc(row.type)+'</td><td>'+esc(row.message)+'</td></tr>').join('')+'</tbody></table></div>' : '<div class="small text-success">Tidak ada exception terbuka.</div>';
    html += '<div class="mt-2"><a class="small" href="'+esc(root.dataset.eisUrl)+'">Lihat detail kinerja &rarr;</a></div>';
    if (best?.employee_id) html += '<a class="small ms-3" href="'+esc(root.dataset.eisDetailTemplate.replace('__ID__', best.employee_id))+'">Detail staf terbaik &rarr;</a>';
    document.getElementById('esEisPanel').innerHTML = html;
  }catch(e){ document.getElementById('esEisPanel').innerHTML = '<div class="small text-danger">Gagal memuat ringkasan EIS.</div>'; } }
  function reload(){ updateDrillLinks(); loadSummary(); loadCharts(); loadAlerts(); loadIntegration(); loadTarget(); loadEis(); }
  document.querySelectorAll('#esFilter [data-preset]').forEach(btn=>btn.addEventListener('click',()=>{ range={preset:btn.dataset.preset}; document.querySelectorAll('#esFilter [data-preset]').forEach(b=>b.classList.toggle('btn-primary',b===btn)); document.querySelectorAll('#esFilter [data-preset]').forEach(b=>b.classList.toggle('btn-outline-primary',b!==btn)); document.getElementById('esFrom').value=''; document.getElementById('esTo').value=''; reload(); }));
  document.getElementById('esApplyCustom').addEventListener('click',()=>{ const f=document.getElementById('esFrom').value,t=document.getElementById('esTo').value; if(f&&t){ range={from:f,to:t}; document.querySelectorAll('#esFilter [data-preset]').forEach(b=>{b.classList.remove('btn-primary'); b.classList.add('btn-outline-primary');}); reload(); }});
  document.addEventListener('lm:themechange', ()=>{ loadCharts(); });
  reload();
})();
</script>
@endsection
