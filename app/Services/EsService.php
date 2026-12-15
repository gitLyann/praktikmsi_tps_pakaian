<?php

namespace App\Services;

use App\Models\Chatbot;
use App\Models\ChatbotLog;
use App\Models\DssRun;
use App\Models\EsExternalFactor;
use App\Models\EsKpiTarget;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\RestockRequest;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EsService
{
    /** @var array<string,mixed> */
    private array $cache = [];

    public function __construct(
        private readonly RestockRecommendationService $restockRecommendationService,
        private readonly TransactionCustomerResolver $customerResolver,
    ) {}

    /**
     * @param  array{from:Carbon,to:Carbon,previousFrom:Carbon,previousTo:Carbon,days:int,label:string}  $range
     */
    public function kpiSummary(array $range): array
    {
        $key = $range['from']->toDateString().':'.$range['to']->toDateString();

        return $this->cache['kpi:'.$key] ??= $this->buildKpiSummary($range);
    }

    /**
     * @param  array{from:Carbon,to:Carbon,previousFrom:Carbon,previousTo:Carbon,days:int,label:string}  $range
     */
    private function buildKpiSummary(array $range): array
    {
        $current = $this->completedRevenueAndCount($range['from'], $range['to']);
        $previous = $this->completedRevenueAndCount($range['previousFrom'], $range['previousTo']);
        $change = $this->percentChange($previous['revenue'], $current['revenue']);

        $criticalThreshold = (int) config('es.critical_stock_threshold', 5);
        $critical = Product::query()->where('stock', '<=', $criticalThreshold)->count();
        $pending = RestockRequest::query()->where('status', 'pending')->count();
        $staleRestock = RestockRequest::query()
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subDays((int) config('es.pending_restock_days', 2)))
            ->count();

        $topChart = $this->topProducts($range, 1);
        $top = $topChart['datasets'][0]['data'][0] ?? 0;
        $topLabel = $topChart['labels'][0] ?? '-';
        $bestSupplier = $this->bestSupplierFromLatestRun();

        $aov = $current['count'] > 0 ? round($current['revenue'] / $current['count'], 2) : 0.0;
        $prevAov = $previous['count'] > 0 ? round($previous['revenue'] / $previous['count'], 2) : 0.0;
        $aovChange = $this->percentChange($prevAov, $aov);

        $cancel = $this->cancellationRate($range['from'], $range['to']);
        $cancelPrev = $this->cancellationRate($range['previousFrom'], $range['previousTo']);

        $period = $this->periodForDate($range['to']);
        $target = $this->targetForPeriod($period);

        $revenueTarget = (float) ($target['revenue_target'] ?? 0);
        $txTarget = (int) ($target['transaction_target'] ?? 0);
        $aovTarget = (float) ($target['avg_order_value_target'] ?? 0);
        $maxCancel = (float) ($target['max_cancellation_rate'] ?? config('es.default_max_cancellation_rate', 10));

        $pendingOrders = Transaction::query()
            ->where('status', Transaction::STATUS_PENDING)
            ->whereBetween('date', [$range['from'], $range['to']])
            ->count();
        $pendingOverHours = Transaction::query()
            ->where('status', Transaction::STATUS_PENDING)
            ->where('created_at', '<=', now()->subHours((int) config('es.pending_order_hours', 24)))
            ->count();

        $criticalCard = $this->kpiCard('Stok Kritis', $critical, null, null, 0, 'number', 'lower_better', ['threshold' => $criticalThreshold]);
        $criticalCard['status'] = $critical > 0 ? 'danger' : 'safe';
        $criticalCard['status_label'] = $critical > 0 ? 'Kritis' : 'Aman';
        $criticalCard['note'] = $critical > 0 ? 'Produk dengan stok <= '.$criticalThreshold.' unit.' : 'Tidak ada produk di bawah ambang.';

        $pendingCard = $this->kpiCard('Restock Pending', $pending, null, null, 0, 'number', 'lower_better');
        $pendingCard['status'] = $staleRestock > 0 ? 'danger' : ($pending > 0 ? 'warning' : 'safe');
        $pendingCard['status_label'] = $staleRestock > 0 ? 'Kritis' : ($pending > 0 ? 'Waspada' : 'Aman');
        $pendingCard['note'] = $staleRestock > 0
            ? $staleRestock.' pengajuan menunggu lebih dari '.(int) config('es.pending_restock_days', 2).' hari.'
            : 'Tidak ada pengajuan restock menua.';

        $cogs = $this->completedCogs($range['from'], $range['to']);
        $prevCogs = $this->completedCogs($range['previousFrom'], $range['previousTo']);
        $grossProfit = round($current['revenue'] - $cogs, 2);
        $prevGrossProfit = round($previous['revenue'] - $prevCogs, 2);
        $grossMargin = $current['revenue'] > 0 ? round(($grossProfit / $current['revenue']) * 100, 2) : 0.0;
        $prevGrossMargin = $previous['revenue'] > 0 ? round(($prevGrossProfit / $previous['revenue']) * 100, 2) : 0.0;

        return [
            'revenue' => $this->kpiCard('Omzet', $current['revenue'], $previous['revenue'], $change, $revenueTarget, 'currency', 'higher_better'),
            'transactions' => $this->kpiCard('Transaksi Selesai', $current['count'], $previous['count'], $this->percentChange($previous['count'], $current['count']), $txTarget, 'number', 'higher_better'),
            'avg_order_value' => $this->kpiCard('Rata-rata Nilai Transaksi', $aov, $prevAov, $aovChange, $aovTarget, 'currency', 'higher_better'),
            'cancellation_rate' => $this->kpiCard('Tingkat Pembatalan', $cancel['rate'], $cancelPrev['rate'], $this->percentChange($cancelPrev['rate'], $cancel['rate']), $maxCancel, 'percent', 'lower_better', [
                'cancelled' => $cancel['cancelled'],
                'total' => $cancel['total'],
                'note' => $cancel['cancelled'].' dari '.$cancel['total'].' transaksi pada periode ini.',
            ]),
            'critical_stock' => $criticalCard,
            'pending_restock' => $pendingCard,
            'gross_profit' => $this->kpiCard('Laba Kotor (Estimasi)', $grossProfit, $prevGrossProfit, $this->percentChange($prevGrossProfit, $grossProfit), 0, 'currency', 'higher_better', [
                'note' => 'Omzet selesai dikurangi HPP (qty x cost_price produk; cost_price kosong dihitung 0).',
            ]),
            'gross_margin' => $this->kpiCard('Margin Kotor (Estimasi)', $grossMargin, $prevGrossMargin, $this->percentChange($prevGrossMargin, $grossMargin), 0, 'percent', 'higher_better', [
                'note' => 'Persentase laba kotor terhadap omzet transaksi selesai.',
            ]),
            'top_product' => ['name' => $topLabel, 'sold' => $top ?? 0, 'value' => $topLabel, 'label' => 'Produk Terlaris'],
            'best_supplier' => $bestSupplier,
            'supplier_summary' => $this->supplierSummary(),
            'pending_orders' => [
                'value' => $pendingOrders,
                'over_24h' => $pendingOverHours,
                'hours' => (int) config('es.pending_order_hours', 24),
            ],
            'active_factors' => $this->externalFactors($range),
            'period' => ['label' => $range['label'], 'from' => $range['from']->toDateString(), 'to' => $range['to']->toDateString()],
            'previous_period' => ['from' => $range['previousFrom']->toDateString(), 'to' => $range['previousTo']->toDateString()],
            'target_period' => $period,
            'target' => $target,
        ];
    }

    /**
     * @param  array<string,mixed>  $extra
     * @return array<string,mixed>
     */
    private function kpiCard(string $label, float|int $value, float|int|null $previous, ?float $changePercent, float|int $target, string $format, string $direction, array $extra = []): array
    {
        $targetValue = (float) $target;
        $hasTarget = $targetValue > 0;
        $achievement = null;
        $status = 'info';
        $statusLabel = 'Tanpa target';

        if ($hasTarget) {
            if ($direction === 'lower_better') {
                // Metrik "lebih kecil lebih baik" (mis. pembatalan): capaian = target/batas aktual.
                $achievement = $value > 0 ? round(($targetValue / (float) $value) * 100, 2) : 100.0;
                $ratio = (float) $value <= $targetValue ? 1.0 : ($targetValue / max((float) $value, 0.0001));
            } else {
                $achievement = round(((float) $value / $targetValue) * 100, 2);
                $ratio = (float) $value / $targetValue;
            }
            [$status, $statusLabel] = $this->statusFromRatio($ratio, $direction);
        }

        $arrow = 'flat';
        if ($changePercent !== null) {
            $arrow = $changePercent > 0 ? 'up' : ($changePercent < 0 ? 'down' : 'flat');
        }

        return array_merge([
            'label' => $label,
            'value' => $value,
            'previous' => $previous,
            'change_percent' => $changePercent,
            'direction' => $arrow,
            'target' => $hasTarget ? $targetValue : null,
            'achievement_percent' => $achievement,
            'status' => $status,
            'status_label' => $statusLabel,
            'format' => $format,
            'target_direction' => $direction,
        ], $extra);
    }

    private function percentChange(float|int $previous, float|int $current): float
    {
        if ((float) $previous == 0.0) {
            return (float) $current > 0 ? 100.0 : 0.0;
        }

        return round((((float) $current - (float) $previous) / (float) $previous) * 100, 2);
    }

    /**
     * @return array{0:string,1:string}
     */
    private function statusFromRatio(float $ratio, string $direction): array
    {
        // ratio: 1 = tepat target (higher_better) atau tepat batas (lower_better)
        if ($direction === 'lower_better') {
            if ($ratio >= 1.0) {
                return ['safe', 'Aman'];
            }
            if ($ratio >= 0.8) {
                return ['warning', 'Waspada'];
            }

            return ['danger', 'Kritis'];
        }

        if ($ratio >= 1.0) {
            return ['safe', 'Aman'];
        }
        if ($ratio >= 0.8) {
            return ['warning', 'Waspada'];
        }

        return ['danger', 'Kritis'];
    }

    private function periodForDate(Carbon $date): string
    {
        return $date->format('Y-m');
    }

    /**
     * @return array<string,mixed>
     */
    public function targetForPeriod(string $period): array
    {
        $target = EsKpiTarget::query()->where('period', $period)->first();

        return [
            'period' => $period,
            'revenue_target' => (float) ($target?->revenue_target ?? 0),
            'transaction_target' => (int) ($target?->transaction_target ?? 0),
            'avg_order_value_target' => (float) ($target?->avg_order_value_target ?? 0),
            'max_cancellation_rate' => $target?->max_cancellation_rate !== null ? (float) $target->max_cancellation_rate : (float) config('es.default_max_cancellation_rate', 10),
            'has_target' => $target !== null,
        ];
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    public function saveTarget(array $data, ?int $userId): array
    {
        $payload = [
            'revenue_target' => (float) $data['revenue_target'],
            'transaction_target' => isset($data['transaction_target']) && $data['transaction_target'] !== '' ? (int) $data['transaction_target'] : null,
            'avg_order_value_target' => isset($data['avg_order_value_target']) && $data['avg_order_value_target'] !== '' ? (float) $data['avg_order_value_target'] : null,
            'max_cancellation_rate' => isset($data['max_cancellation_rate']) && $data['max_cancellation_rate'] !== '' ? (float) $data['max_cancellation_rate'] : null,
            'created_by' => $userId,
        ];

        EsKpiTarget::query()->updateOrCreate(['period' => $data['period']], $payload);

        return $this->revenueTarget($data['period']);
    }

    /**
     * @param  array{from:Carbon,to:Carbon,previousFrom:Carbon,previousTo:Carbon,days:int,label:string}  $range
     */
    public function revenueTrend(array $range): array
    {
        $daily = $range['days'] <= (int) config('es.daily_trend_max_days', 90);
        $rows = $this->completedDailyTotals($range['from'], $range['to']);
        $prevRows = $this->completedDailyTotals($range['previousFrom'], $range['previousTo']);
        $byDay = [];
        foreach ($rows as $row) {
            $byDay[Carbon::parse($row->day)->toDateString()] = (float) $row->revenue;
        }
        $byPrev = [];
        foreach ($prevRows as $row) {
            $byPrev[Carbon::parse($row->day)->toDateString()] = (float) $row->revenue;
        }

        if ($daily) {
            $labels = [];
            $data = [];
            $prev = [];
            $buckets = [];
            $cursor = $range['from']->copy()->startOfDay();
            $end = $range['to']->copy()->startOfDay();
            $prevCursor = $range['previousFrom']->copy()->startOfDay();
            while ($cursor->lte($end)) {
                $key = $cursor->toDateString();
                $labels[] = $cursor->format('d/m');
                $data[] = round($byDay[$key] ?? 0, 2);
                $prev[] = round($byPrev[$prevCursor->toDateString()] ?? 0, 2);
                $buckets[] = ['key' => $key, 'label' => $cursor->format('d/m'), 'from' => $key, 'to' => $key];
                $cursor->addDay();
                $prevCursor->addDay();
            }

            return $this->chart($labels, [
                ['label' => 'Omzet', 'data' => $data],
                ['label' => 'Periode sebelumnya', 'data' => $prev],
            ], [
                'mode' => 'daily',
                'comparison' => true,
                'granularity' => 'Harian',
                'buckets' => $buckets,
                'factors' => $this->externalFactors($range),
            ]);
        }

        $months = $this->groupMonthly($rows);
        $prevMonths = $this->groupMonthly($prevRows);
        $labels = [];
        $data = [];
        $prev = [];
        $buckets = [];
        $prevKeys = array_keys($prevMonths);
        $i = 0;
        foreach (array_keys($months) as $m) {
            $from = Carbon::createFromFormat('Y-m', $m)->startOfMonth();
            $labels[] = $from->translatedFormat('M Y');
            $data[] = round($months[$m], 2);
            $prev[] = round($prevMonths[$prevKeys[$i] ?? ''] ?? 0, 2);
            $buckets[] = ['key' => $m, 'label' => $from->translatedFormat('M Y'), 'from' => $from->toDateString(), 'to' => $from->copy()->endOfMonth()->toDateString()];
            $i++;
        }

        return $this->chart($labels, [
            ['label' => 'Omzet', 'data' => $data],
            ['label' => 'Periode sebelumnya', 'data' => $prev],
        ], [
            'mode' => 'monthly',
            'comparison' => true,
            'granularity' => 'Bulanan',
            'buckets' => $buckets,
            'factors' => $this->externalFactors($range),
        ]);
    }

    /**
     * @return array<string,float>
     */
    private function groupMonthly(Collection $rows): array
    {
        $months = [];
        foreach ($rows as $row) {
            $m = Carbon::parse($row->day)->format('Y-m');
            $months[$m] = ($months[$m] ?? 0) + (float) $row->revenue;
        }
        ksort($months);

        return array_slice($months, -12, 12, true);
    }

    /**
     * Tren jumlah transaksi selesai (harian/mingguan/bulanan) + pembanding periode sebelumnya.
     *
     * @param  array{from:Carbon,to:Carbon,previousFrom:Carbon,previousTo:Carbon,days:int,label:string}  $range
     */
    public function transactionTrend(array $range, ?string $granularity = null): array
    {
        $mode = $granularity ?: ($range['days'] <= 31 ? 'daily' : ($range['days'] <= 120 ? 'weekly' : 'monthly'));

        $current = $this->dailyCountMap($range['from'], $range['to']);
        $previous = $this->dailyCountMap($range['previousFrom'], $range['previousTo']);

        $labels = [];
        $data = [];
        $prev = [];
        $buckets = [];

        if ($mode === 'daily') {
            $cursor = $range['from']->copy()->startOfDay();
            $end = $range['to']->copy()->startOfDay();
            $prevCursor = $range['previousFrom']->copy()->startOfDay();
            while ($cursor->lte($end)) {
                $key = $cursor->toDateString();
                $labels[] = $cursor->format('d/m');
                $data[] = $current[$key] ?? 0;
                $prev[] = $previous[$prevCursor->toDateString()] ?? 0;
                $buckets[] = ['key' => $key, 'label' => $cursor->format('d/m'), 'from' => $key, 'to' => $key];
                $cursor->addDay();
                $prevCursor->addDay();
            }
        } elseif ($mode === 'weekly') {
            $currentWeeks = $this->groupCountsByBucket($current, 'week');
            $previousWeeks = $this->groupCountsByBucket($previous, 'week');
            $cursor = $range['from']->copy()->startOfWeek();
            $end = $range['to']->copy()->startOfWeek();
            $prevCursor = $range['previousFrom']->copy()->startOfWeek();
            while ($cursor->lte($end)) {
                $key = $cursor->toDateString();
                $labels[] = 'Minggu '.$cursor->format('d/m');
                $data[] = $currentWeeks[$key] ?? 0;
                $prev[] = $previousWeeks[$prevCursor->toDateString()] ?? 0;
                $buckets[] = ['key' => $key, 'label' => 'Minggu '.$cursor->format('d/m'), 'from' => $key, 'to' => $cursor->copy()->endOfWeek()->toDateString()];
                $cursor->addWeek();
                $prevCursor->addWeek();
            }
        } else {
            $currentMonths = $this->groupCountsByBucket($current, 'month');
            $previousMonths = $this->groupCountsByBucket($previous, 'month');
            $cursor = $range['from']->copy()->startOfMonth();
            $end = $range['to']->copy()->startOfMonth();
            $prevCursor = $range['previousFrom']->copy()->startOfMonth();
            while ($cursor->lte($end)) {
                $key = $cursor->format('Y-m');
                $labels[] = $cursor->translatedFormat('M Y');
                $data[] = $currentMonths[$key] ?? 0;
                $prev[] = $previousMonths[$prevCursor->format('Y-m')] ?? 0;
                $buckets[] = ['key' => $key, 'label' => $cursor->translatedFormat('M Y'), 'from' => $cursor->toDateString(), 'to' => $cursor->copy()->endOfMonth()->toDateString()];
                $cursor->addMonth();
                $prevCursor->addMonth();
            }
        }

        return $this->chart($labels, [
            ['label' => 'Transaksi selesai', 'data' => $data],
            ['label' => 'Periode sebelumnya', 'data' => $prev],
        ], [
            'mode' => $mode,
            'comparison' => true,
            'granularity' => ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'][$mode] ?? $mode,
            'buckets' => $buckets,
            'factors' => $this->externalFactors($range),
        ]);
    }

    /**
     * @param  array<string,int>  $map
     * @return array<string,int>
     */
    private function groupCountsByBucket(array $map, string $bucket): array
    {
        $grouped = [];
        foreach ($map as $day => $count) {
            $date = Carbon::parse($day);
            $key = $bucket === 'week' ? $date->copy()->startOfWeek()->toDateString() : $date->format('Y-m');
            $grouped[$key] = ($grouped[$key] ?? 0) + $count;
        }
        ksort($grouped);

        return $grouped;
    }

    /**
     * @return array<string,int>
     */
    private function dailyCountMap(Carbon $from, Carbon $to): array
    {
        $map = [];
        foreach ($this->completedDailyCounts($from, $to) as $row) {
            $map[Carbon::parse($row->day)->toDateString()] = (int) $row->cnt;
        }

        return $map;
    }

    public function salesByCategory(array $range): array
    {
        $rows = DB::table('transaction_details')
            ->join('transactions', 'transactions.id', '=', 'transaction_details.transaction_id')
            ->join('products', 'products.id', '=', 'transaction_details.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('transactions.status', 'completed')
            ->whereBetween('transactions.date', [$range['from'], $range['to']])
            ->groupBy('products.category_id', 'categories.name')
            ->selectRaw('COALESCE(categories.name, ?) as label, SUM(transaction_details.subtotal) as total, SUM(transaction_details.quantity) as qty', ['Tanpa Kategori'])
            ->orderByDesc('total')->get();

        return $this->chart($rows->pluck('label')->all(), [
            ['label' => 'Penjualan', 'data' => $rows->map(fn ($r) => round((float) $r->total, 2))->all()],
        ], ['qty' => $rows->map(fn ($r) => (int) $r->qty)->all()]);
    }

    public function topProducts(array $range, ?int $limit = null): array
    {
        $limit = $limit ?? (int) config('es.top_products_limit', 5);
        $key = 'top:'.$range['from']->toDateString().':'.$range['to']->toDateString().':'.$limit;

        return $this->cache[$key] ??= $this->buildTopProducts($range, $limit);
    }

    private function buildTopProducts(array $range, int $limit): array
    {
        $rows = DB::table('transaction_details')
            ->join('transactions', 'transactions.id', '=', 'transaction_details.transaction_id')
            ->join('products', 'products.id', '=', 'transaction_details.product_id')
            ->where('transactions.status', 'completed')
            ->whereBetween('transactions.date', [$range['from'], $range['to']])
            ->groupBy('transaction_details.product_id', 'products.name')
            ->selectRaw('products.name as label, SUM(transaction_details.quantity) as qty')
            ->orderByDesc('qty')->limit($limit)->get();

        return $this->chart($rows->pluck('label')->all(), [['label' => 'Qty Terjual', 'data' => $rows->pluck('qty')->map(fn ($v) => (int) $v)->all()]]);
    }

    public function paymentMethods(array $range): array
    {
        $rows = DB::table('transactions')
            ->where('status', 'completed')
            ->whereBetween('date', [$range['from'], $range['to']])
            ->groupBy('payment_method')
            ->selectRaw('payment_method, COUNT(*) as total, SUM(total) as revenue')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $label = $this->paymentLabel($row->payment_method);
            if (! isset($grouped[$label])) {
                $grouped[$label] = ['count' => 0, 'revenue' => 0.0];
            }
            $grouped[$label]['count'] += (int) $row->total;
            $grouped[$label]['revenue'] += (float) $row->revenue;
        }
        uasort($grouped, fn ($a, $b) => $b['count'] <=> $a['count']);
        $labels = array_keys($grouped);
        $data = array_map(fn ($l) => $grouped[$l]['count'], $labels);
        $revenue = array_map(fn ($l) => round($grouped[$l]['revenue'], 2), $labels);

        return $this->chart($labels, [['label' => 'Transaksi', 'data' => $data]], ['revenue' => $revenue]);
    }

    public function orderStatus(array $range): array
    {
        $rows = DB::table('transactions')
            ->whereBetween('date', [$range['from'], $range['to']])
            ->groupBy('status')
            ->selectRaw('status as label, COUNT(*) as total')
            ->orderBy('status')->get();

        $labelMap = [
            'pending' => 'Menunggu',
            'processing' => 'Diproses',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
        ];

        return $this->chart(
            $rows->map(fn ($r) => $labelMap[$r->label] ?? ucfirst((string) $r->label))->all(),
            [['label' => 'Jumlah', 'data' => $rows->pluck('total')->map(fn ($v) => (int) $v)->all()]],
            ['raw_status' => $rows->pluck('label')->all()]
        );
    }

    public function stockVsReorder(): array
    {
        return $this->cache['stock_vs'] ??= $this->buildStockVsReorder();
    }

    private function buildStockVsReorder(): array
    {
        $analysis = $this->restockRecommendationService->analyze();
        $items = $analysis['items']->map(fn (array $item) => [
            'product' => $item['product']->name,
            'stock' => $item['current_stock'],
            'reorder_point' => $item['reorder_point'],
            'needs_restock' => $item['needs_restock'],
        ])->values();
        $need = $items->where('needs_restock', true)->values()->take(15);
        $meta = ['total_products' => $items->count()];
        if ($need->isEmpty()) {
            $meta['message'] = 'Semua stok di atas reorder point - tidak ada produk perlu restock.';
        }

        return [
            'items' => $items,
            'chart' => $this->chart($need->pluck('product')->all(), [
                ['label' => 'Stok', 'data' => $need->pluck('stock')->all()],
                ['label' => 'Reorder Point', 'data' => $need->pluck('reorder_point')->all()],
            ], $meta),
        ];
    }

    public function supplierRanking(): array
    {
        $run = $this->latestSupplierRun();
        $scores = $this->extractSupplierScores($run);
        if (! $scores) {
            return $this->chart([], [['label' => 'Skor V (SAW)', 'data' => []]], ['empty' => true, 'message' => 'Belum ada analisis DSS.']);
        }

        return $this->chart(array_column($scores, 'label'), [['label' => 'Skor V (SAW)', 'data' => array_column($scores, 'score')]], [
            'run_id' => $run?->id,
            'created_at' => $run?->created_at?->toDateTimeString(),
            'rank' => array_column($scores, 'rank'),
        ]);
    }

    /**
     * Ringkasan pemasok dari run SAW terbaru (skor V).
     *
     * @return array<string,mixed>
     */
    public function supplierSummary(): array
    {
        $run = $this->latestSupplierRun();
        $scores = $this->extractSupplierScores($run);
        $threshold = (float) config('es.low_supplier_score', 0.4);
        $items = array_map(fn (array $row) => $row + [
            'low' => (float) $row['score'] < $threshold,
            'low_threshold' => $threshold,
        ], $scores);

        return [
            'run_id' => $run?->id,
            'run_name' => $run?->name,
            'type' => $run?->type,
            'created_at' => $run?->created_at?->toDateTimeString(),
            'items' => $items,
            'best' => $items[0] ?? null,
            'low_threshold' => $threshold,
        ];
    }

    public function alerts(array $range): array
    {
        $alerts = [];
        $summary = $this->kpiSummary($range);
        $link = fn (string $type, array $extra = []) => route('admin.es.drilldown', array_merge([
            'type' => $type,
            'from' => $range['from']->toDateString(),
            'to' => $range['to']->toDateString(),
        ], $extra));

        $drop = abs(min(0, (float) ($summary['revenue']['change_percent'] ?? 0)));
        $threshold = (float) config('es.sales_drop_percent', 20);
        if (($summary['revenue']['change_percent'] ?? 0) < 0 && $drop >= $threshold) {
            $alerts[] = ['level' => 'danger', 'title' => 'Penjualan turun', 'message' => "Omzet turun {$drop}% dibanding periode sebelumnya.", 'source' => 'TPS', 'link' => $link('revenue')];
        }

        $criticalThreshold = (int) config('es.critical_stock_threshold', 5);
        $criticalProducts = Product::query()->where('stock', '<=', $criticalThreshold)->orderBy('stock')->limit(5)->pluck('name')->all();
        if ($criticalProducts) {
            $alerts[] = ['level' => 'warning', 'title' => 'Stok kritis', 'message' => 'Produk perlu perhatian: '.implode(', ', $criticalProducts).'.', 'source' => 'OAS', 'link' => $link('stock')];
        }

        $pendingDays = (int) config('es.pending_restock_days', 2);
        $cutoff = now()->subDays($pendingDays);
        $stale = RestockRequest::query()->where('status', 'pending')->where('created_at', '<=', $cutoff)->count();
        if ($stale > 0) {
            $alerts[] = ['level' => 'warning', 'title' => 'Restock pending lama', 'message' => "{$stale} pengajuan restock pending lebih dari {$pendingDays} hari.", 'source' => 'OAS', 'link' => route('admin.dashboard').'#persetujuan-restock'];
        }

        // Transaksi pending > 24 jam
        $pendingOrderHours = (int) config('es.pending_order_hours', 24);
        $staleOrders = (int) ($summary['pending_orders']['over_24h'] ?? 0);
        if ($staleOrders > 0) {
            $alerts[] = ['level' => 'danger', 'title' => 'Pesanan menunggu lama', 'message' => "{$staleOrders} pesanan pending lebih dari {$pendingOrderHours} jam belum dikonfirmasi.", 'source' => 'TPS', 'link' => $link('pending_orders')];
        }

        // Lonjakan pembatalan
        $cancel = $summary['cancellation_rate'] ?? null;
        $cancelRate = (float) ($cancel['value'] ?? 0);
        $maxCancel = (float) config('es.cancellation_spike_rate', 20);
        if ($cancelRate >= $maxCancel && (int) ($cancel['total'] ?? 0) > 0) {
            $alerts[] = ['level' => 'danger', 'title' => 'Lonjakan pembatalan', 'message' => "Tingkat pembatalan {$cancelRate}% (batas waspada {$maxCancel}%).", 'source' => 'TPS', 'link' => $link('cancelled_orders')];
        }

        // Pemasok skor SAW rendah
        $low = $this->lowScoreSuppliers();
        if ($low !== []) {
            $alerts[] = ['level' => 'warning', 'title' => 'Skor pemasok rendah', 'message' => 'Pemasok dengan skor V (SAW) rendah: '.implode(', ', $low).'.', 'source' => 'DSS', 'link' => $link('supplier')];
        }

        $rankChange = $this->supplierRankChangeAlert();
        if ($rankChange) {
            $rankChange['link'] = route('admin.dss');
            $alerts[] = $rankChange;
        }

        // Faktor eksternal negatif yang sedang berlaku.
        $negativeFactors = array_values(array_filter($summary['active_factors'] ?? [], fn (array $f) => $f['impact'] === 'negative'));
        if ($negativeFactors !== []) {
            $alerts[] = [
                'level' => 'info',
                'title' => 'Faktor eksternal negatif',
                'message' => 'Sedang berlaku: '.implode(', ', array_column($negativeFactors, 'name')).'.',
                'source' => 'ES',
                'link' => route('admin.es').'#faktor-eksternal',
            ];
        }

        return ['items' => $alerts, 'count' => count($alerts)];
    }

    /**
     * @return array<int,string>
     */
    private function lowScoreSuppliers(): array
    {
        $run = $this->latestSupplierRun();
        $scores = $this->extractSupplierScores($run);
        $threshold = (float) config('es.low_supplier_score', 0.4);
        $names = [];
        foreach ($scores as $row) {
            if ((float) $row['score'] < $threshold) {
                $names[] = $row['label'].' (V='.number_format((float) $row['score'], 4).')';
            }
        }

        return $names;
    }

    public function integration(array $range): array
    {
        $tps = $this->completedRevenueAndCount($range['from'], $range['to']);
        $pending = RestockRequest::query()->where('status', 'pending')->count();
        $avgApproval = $this->averageApprovalHours();
        $chatCount = Chatbot::query()->count();
        $conversations = ChatbotLog::query()->whereBetween('created_at', [$range['from'], $range['to']])->count();
        $answered = ChatbotLog::query()->whereBetween('created_at', [$range['from'], $range['to']])->where('matched', true)->count();
        $matchRate = $conversations > 0 ? round($answered / $conversations * 100, 1) : null;
        $topics = Chatbot::query()->latest()->limit(5)->get()->map(function ($c) {
            $q = (string) $c->queries;

            return mb_strlen($q) > 60 ? mb_substr($q, 0, 57).'...' : $q;
        })->values()->all();
        $statusCounts = DB::table('transactions')->whereBetween('date', [$range['from'], $range['to']])->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status')->all();
        $activeProducts = Product::query()->count();
        $best = $this->bestSupplierFromLatestRun();
        $needRestock = $this->stockVsReorder()['items']->where('needs_restock', true)->count();
        $latestRun = $this->latestSupplierRun();

        return [
            'flow' => ['TPS', 'OAS', 'KMS', 'MIS', 'DSS', 'ES'],
            'systems' => [
                ['key' => 'tps', 'name' => 'TPS', 'desc' => 'Transaction Processing', 'metrics' => [['label' => 'Transaksi (completed)', 'value' => $tps['count']], ['label' => 'Omzet', 'value' => $tps['revenue'], 'format' => 'currency']], 'link' => route('admin.dashboard').'#analisis-mis'],
                ['key' => 'oas', 'name' => 'OAS', 'desc' => 'Office Automation', 'metrics' => [['label' => 'Restock pending', 'value' => $pending], ['label' => 'Rata-rata approval', 'value' => $avgApproval, 'format' => 'hours']], 'link' => route('admin.dashboard').'#persetujuan-restock'],
                ['key' => 'kms', 'name' => 'KMS', 'desc' => 'Knowledge Management', 'metrics' => [['label' => 'Percakapan (periode)', 'value' => $conversations], ['label' => 'Terjawab otomatis', 'value' => $matchRate === null ? '-' : $matchRate.'%'], ['label' => 'Basis FAQ', 'value' => $chatCount], ['label' => 'Topik FAQ terbaru', 'value' => $topics ?: ['-'], 'format' => 'list']], 'link' => route('admin.dashboard')],
                ['key' => 'mis', 'name' => 'MIS', 'desc' => 'Management Information', 'metrics' => [['label' => 'Status transaksi', 'value' => $statusCounts, 'format' => 'map'], ['label' => 'Produk aktif', 'value' => $activeProducts]], 'link' => route('admin.dashboard').'#analisis-mis'],
                ['key' => 'dss', 'name' => 'DSS', 'desc' => 'Decision Support', 'metrics' => [['label' => 'Supplier terbaik', 'value' => $best['name'] ?? '-'], ['label' => 'Produk perlu restock', 'value' => $needRestock], ['label' => 'Analisis terakhir', 'value' => $latestRun?->created_at?->format('d/m/Y H:i') ?? '-']], 'link' => route('admin.dss')],
            ],
        ];
    }

    public function revenueTarget(string $period): array
    {
        $target = $this->targetForPeriod($period);
        $from = Carbon::createFromFormat('Y-m', $period)->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $actual = $this->completedRevenueAndCount($from, min($to, now()->endOfDay()));
        $cancel = $this->cancellationRate($from, min($to, now()->endOfDay()));
        $goal = (float) ($target['revenue_target'] ?? 0);
        $percent = $goal > 0 ? round(($actual['revenue'] / $goal) * 100, 2) : 0.0;
        $txTarget = (int) ($target['transaction_target'] ?? 0);
        $aovTarget = (float) ($target['avg_order_value_target'] ?? 0);
        $aov = $actual['count'] > 0 ? round($actual['revenue'] / $actual['count'], 2) : 0.0;

        return [
            'period' => $period,
            'target' => $goal,
            'actual' => $actual['revenue'],
            'actual_transactions' => $actual['count'],
            'percent' => min(100, $percent),
            'percent_raw' => $percent,
            'remaining' => max(0, $goal - $actual['revenue']),
            'has_target' => ($target['has_target'] ?? false),
            'transaction_target' => $txTarget,
            'transaction_percent' => $txTarget > 0 ? round($actual['count'] / $txTarget * 100, 2) : null,
            'avg_order_value_target' => $aovTarget,
            'avg_order_value_actual' => $aov,
            'avg_order_value_percent' => $aovTarget > 0 ? round($aov / $aovTarget * 100, 2) : null,
            'max_cancellation_rate' => (float) ($target['max_cancellation_rate'] ?? config('es.default_max_cancellation_rate', 10)),
            'cancellation_rate' => $cancel['rate'],
        ];
    }

    /**
     * Faktor eksternal yang berlaku pada rentang periode.
     *
     * @param  array{from:Carbon,to:Carbon}  $range
     * @return array<int,array<string,mixed>>
     */
    public function externalFactors(array $range): array
    {
        return EsExternalFactor::query()
            ->activeOn($range['from']->toDateString(), $range['to']->toDateString())
            ->orderBy('start_date')
            ->get()
            ->map(fn (EsExternalFactor $factor) => [
                'id' => $factor->id,
                'name' => $factor->name,
                'category' => $factor->category,
                'category_label' => $factor->categoryLabel(),
                'impact' => $factor->impact,
                'impact_label' => $factor->impactLabel(),
                'start_date' => $factor->start_date?->toDateString(),
                'end_date' => $factor->end_date?->toDateString(),
                'description' => $factor->description,
            ])->all();
    }

    /**
     * @return Collection<int,EsExternalFactor>
     */
    public function allExternalFactors(): Collection
    {
        return EsExternalFactor::query()->orderByDesc('start_date')->get();
    }

    /**
     * Data drill-down untuk KPI/titik tren.
     *
     * @param  array{from:Carbon,to:Carbon,previousFrom:Carbon,previousTo:Carbon,days:int,label:string}  $range
     * @return array<string,mixed>
     */
    public function drilldown(string $type, array $range): array
    {
        $base = [
            'type' => $type,
            'period' => [
                'from' => $range['from']->toDateString(),
                'to' => $range['to']->toDateString(),
                'label' => $range['label'],
            ],
            'kpi' => $this->kpiSummary($range),
        ];

        return match ($type) {
            'revenue' => array_merge($base, [
                'title' => 'Rincian Omzet',
                'by_category' => $this->categoryBreakdown($range),
                'by_day' => $this->dailyBreakdown($range),
                'transactions' => $this->transactionsInRange($range, Transaction::STATUS_COMPLETED),
            ]),
            'transactions' => array_merge($base, [
                'title' => 'Rincian Transaksi Selesai',
                'transactions' => $this->transactionsInRange($range, Transaction::STATUS_COMPLETED),
            ]),
            'pending_orders' => array_merge($base, [
                'title' => 'Transaksi Menunggu Konfirmasi',
                'transactions' => $this->transactionsInRange($range, Transaction::STATUS_PENDING),
            ]),
            'cancelled_orders' => array_merge($base, [
                'title' => 'Transaksi Dibatalkan',
                'transactions' => $this->transactionsInRange($range, Transaction::STATUS_CANCELLED),
            ]),
            'stock' => array_merge($base, [
                'title' => 'Stok Kritis',
                'products' => $this->criticalProducts(),
            ]),
            'supplier' => array_merge($base, [
                'title' => 'Ringkasan Pemasok (Skor V SAW)',
                'supplier' => $this->supplierSummary(),
            ]),
            default => throw new InvalidArgumentException('Jenis drill-down tidak dikenal.'),
        };
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function categoryBreakdown(array $range): array
    {
        $rows = DB::table('transaction_details')
            ->join('transactions', 'transactions.id', '=', 'transaction_details.transaction_id')
            ->join('products', 'products.id', '=', 'transaction_details.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.date', [$range['from'], $range['to']])
            ->groupBy('products.category_id', 'categories.name')
            ->selectRaw('COALESCE(categories.name, ?) as category, SUM(transaction_details.subtotal) as revenue, SUM(transaction_details.quantity) as qty, COUNT(DISTINCT transactions.id) as transactions, COALESCE(SUM(transaction_details.quantity * COALESCE(products.cost_price, 0)), 0) as cogs, COALESCE(SUM(CASE WHEN products.cost_price IS NULL THEN 1 ELSE 0 END), 0) as missing_cost', ['Tanpa Kategori'])
            ->orderByDesc('revenue')
            ->get();

        return $rows->map(fn ($row) => [
            'category' => (string) $row->category,
            'revenue' => round((float) $row->revenue, 2),
            'qty' => (int) $row->qty,
            'transactions' => (int) $row->transactions,
            'cogs' => round((float) $row->cogs, 2),
            'profit' => round((float) $row->revenue - (float) $row->cogs, 2),
            'missing_cost' => (int) $row->missing_cost,
        ])->all();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function dailyBreakdown(array $range): array
    {
        $revenue = [];
        foreach ($this->completedDailyTotals($range['from'], $range['to']) as $row) {
            $revenue[Carbon::parse($row->day)->toDateString()] = (float) $row->revenue;
        }
        $counts = $this->dailyCountMap($range['from'], $range['to']);

        $out = [];
        $cursor = $range['from']->copy()->startOfDay();
        $end = $range['to']->copy()->startOfDay();
        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            $out[] = [
                'date' => $key,
                'label' => $cursor->format('d/m/Y'),
                'revenue' => round($revenue[$key] ?? 0, 2),
                'transactions' => $counts[$key] ?? 0,
            ];
            $cursor->addDay();
        }

        return $out;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function transactionsInRange(array $range, string $status): array
    {
        $transactions = Transaction::query()
            ->with('employee')
            ->where('status', $status)
            ->whereBetween('date', [$range['from'], $range['to']])
            ->orderByDesc('date')
            ->limit(200)
            ->get();

        // customer_id dapat menunjuk users.id atau customers.id tergantung skema aktif.
        $customerIds = $transactions->pluck('customer_id')->filter()->unique()->values();
        $customerNames = $this->customerResolver->customerForeignKeyTable() === 'users'
            ? User::query()->whereIn('id', $customerIds)->pluck('name', 'id')
            : DB::table('customers')->whereIn('id', $customerIds)->pluck('name', 'id');

        return $transactions
            ->map(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'number' => '#'.$transaction->id,
                'date' => $transaction->date?->format('d/m/Y H:i'),
                'customer' => $customerNames[$transaction->customer_id] ?? '-',
                'employee' => $transaction->employee?->name ?? '-',
                'total' => (float) $transaction->total,
                'payment_method' => $transaction->payment_method_label,
                'status' => $transaction->status,
                'status_label' => $transaction->status_label,
                'cancel_reason' => $transaction->cancel_reason,
                'age_hours' => $transaction->created_at ? round($transaction->created_at->diffInMinutes(now()) / 60, 1) : null,
            ])->all();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function criticalProducts(): array
    {
        $threshold = (int) config('es.critical_stock_threshold', 5);

        return Product::query()
            ->with('category')
            ->where('stock', '<=', $threshold)
            ->orderBy('stock')
            ->limit(200)
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'category' => $product->category?->name ?? 'Tanpa Kategori',
                'stock' => (int) $product->stock,
                'price' => (float) $product->price,
                'threshold' => $threshold,
            ])->all();
    }

    private function completedRevenueAndCount(Carbon $from, Carbon $to): array
    {
        $row = Transaction::query()
            ->where('status', Transaction::STATUS_COMPLETED)
            ->whereBetween('date', [$from, $to])
            ->selectRaw('COALESCE(SUM(total),0) as revenue, COUNT(*) as cnt')
            ->first();

        return ['revenue' => round((float) ($row->revenue ?? 0), 2), 'count' => (int) ($row->cnt ?? 0)];
    }

    /**
     * Estimasi HPP transaksi selesai (qty * cost_price produk).
     * Produk tanpa cost_price dihitung 0 agar tidak memblokir laporan.
     */
    private function completedCogs(Carbon $from, Carbon $to): float
    {
        $row = DB::table('transaction_details')
            ->join('transactions', 'transactions.id', '=', 'transaction_details.transaction_id')
            ->join('products', 'products.id', '=', 'transaction_details.product_id')
            ->where('transactions.status', Transaction::STATUS_COMPLETED)
            ->whereBetween('transactions.date', [$from, $to])
            ->selectRaw('COALESCE(SUM(transaction_details.quantity * COALESCE(products.cost_price, 0)), 0) as cogs')
            ->first();

        return round((float) ($row->cogs ?? 0), 2);
    }

    /**
     * @return array{cancelled:int,total:int,rate:float}
     */
    private function cancellationRate(Carbon $from, Carbon $to): array
    {
        $row = Transaction::query()
            ->whereBetween('date', [$from, $to])
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END),0) as cancelled, COUNT(*) as total")
            ->first();
        $cancelled = (int) ($row->cancelled ?? 0);
        $total = (int) ($row->total ?? 0);

        return [
            'cancelled' => $cancelled,
            'total' => $total,
            'rate' => $total > 0 ? round($cancelled / $total * 100, 2) : 0.0,
        ];
    }

    private function completedDailyTotals(Carbon $from, Carbon $to): Collection
    {
        // DATE(date) didukung SQLite dan MySQL; menghindari fungsi format khusus driver.
        return DB::table('transactions')
            ->where('status', Transaction::STATUS_COMPLETED)
            ->whereBetween('date', [$from, $to])
            ->groupBy(DB::raw('DATE(date)'))
            ->selectRaw('DATE(date) as day, SUM(total) as revenue')
            ->orderBy('day')->get();
    }

    private function completedDailyCounts(Carbon $from, Carbon $to): Collection
    {
        return DB::table('transactions')
            ->where('status', Transaction::STATUS_COMPLETED)
            ->whereBetween('date', [$from, $to])
            ->groupBy(DB::raw('DATE(date)'))
            ->selectRaw('DATE(date) as day, COUNT(*) as cnt')
            ->orderBy('day')->get();
    }

    private function paymentLabel(?string $code): string
    {
        if (! $code) {
            return 'Lainnya';
        }
        // Kelompokkan berdasarkan prefix kode (robust meski payment_methods tidak di-seed pada test).
        $c = strtolower($code);
        if (str_contains($c, 'emoney') || str_contains($c, 'ewallet') || str_contains($c, 'gopay') || str_contains($c, 'ovo') || str_contains($c, 'dana') || str_contains($c, 'shopee') || $code === 'E-Wallet') {
            return 'E-Wallet';
        }
        if (str_contains($c, 'atm') || str_contains($c, 'virtual')) {
            return 'Virtual Account';
        }
        if (str_contains($c, 'direct')) {
            return 'Direct Debit';
        }
        if (str_contains($c, 'gerai') || str_contains($c, 'alfamart') || str_contains($c, 'indomaret')) {
            return 'Gerai';
        }
        if (in_array($c, ['cash', 'cod', 'tunai'], true) || str_contains($c, 'tempat')) {
            return 'Tunai/COD';
        }
        if ($c === 'card' || str_contains($c, 'kartu')) {
            return 'Kartu';
        }
        if (str_contains($c, 'transfer')) {
            return 'Transfer Bank';
        }

        $label = PaymentMethod::labelFor($code);
        $map = [
            'M-Banking' => 'M-Banking', 'Transfer Bank' => 'Transfer Bank', 'Online' => 'Online',
            'Bayar di Tempat (Tunai)' => 'Tunai/COD', 'Cash' => 'Tunai/COD',
        ];

        return $map[$label] ?? $label;
    }

    private function latestSupplierRun(): ?DssRun
    {
        if (! array_key_exists('latest_run', $this->cache)) {
            $this->cache['latest_run'] = DssRun::query()
                // Kompatibilitas riwayat lama: run DSS sebelum Tahap 2 tersimpan sebagai 'vikor'.
                ->whereIn('type', ['saw', 'vikor'])
                ->where('status', 'completed')
                ->latest()
                ->first()
                ?? DssRun::query()->latest()->first();
        }

        return $this->cache['latest_run'];
    }

    /** @return array<int,array{label:string,score:float,rank:int}> */
    private function extractSupplierScores(?DssRun $run): array
    {
        $payload = $run?->payload ?? [];
        // Sumber utama: run SAW (Tahap 2). Kompatibilitas riwayat lama: run 'vikor' (pra-Tahap 2) tetap bisa dibaca.
        $rows = data_get($payload, 'saw.scores', data_get($payload, 'vikor.scores', []));
        if (! is_array($rows) || $rows === []) {
            return [];
        }
        $isSaw = data_get($payload, 'saw') !== null;
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $score = $row['score'] ?? $row['Q'] ?? $row['q'] ?? 0;
            $out[] = [
                'label' => (string) ($row['supplier_name'] ?? ('Supplier #'.($row['supplier_id'] ?? '?'))),
                'score' => round((float) $score, 6),
                'rank' => (int) ($row['rank'] ?? 0),
            ];
        }
        // SAW: skor V lebih besar = lebih baik; VIKOR lama: Q lebih kecil = lebih baik.
        usort($out, fn ($a, $b) => $isSaw ? ($b['score'] <=> $a['score']) : ($a['rank'] <=> $b['rank']));

        return $out;
    }

    private function bestSupplierFromLatestRun(): ?array
    {
        $run = $this->latestSupplierRun();
        $scores = $this->extractSupplierScores($run);
        $best = $scores[0] ?? null;

        // Sumber ranking pemasok: run SAW DSS (skor V, makin besar makin baik).
        return $best ? ['name' => $best['label'], 'q' => $best['score'], 'score' => $best['score'], 'run_id' => $run?->id] : null;
    }

    private function supplierRankChangeAlert(): ?array
    {
        $runs = DssRun::query()
            // Kompatibilitas riwayat lama: run DSS sebelum Tahap 2 tersimpan sebagai 'vikor'.
            ->whereIn('type', ['saw', 'vikor'])
            ->where('status', 'completed')
            ->latest()
            ->limit(2)
            ->get();
        if ($runs->count() < 2) {
            return null;
        }
        $a = $this->extractSupplierScores($runs[0])[0]['label'] ?? null;
        $b = $this->extractSupplierScores($runs[1])[0]['label'] ?? null;
        if ($a && $b && $a !== $b) {
            return ['level' => 'info', 'title' => 'Peringkat supplier berubah', 'message' => "Supplier terbaik berubah dari {$b} ke {$a} (dua analisis DSS terakhir).", 'source' => 'DSS'];
        }

        return null;
    }

    private function averageApprovalHours(): ?float
    {
        $rows = RestockRequest::query()
            ->whereIn('status', ['approved', 'rejected'])
            ->whereColumn('updated_at', '>', 'created_at')
            ->get(['created_at', 'updated_at']);
        if ($rows->isEmpty()) {
            return null;
        }
        $hours = $rows->avg(fn ($r) => $r->created_at->diffInMinutes($r->updated_at) / 60);

        return round((float) $hours, 2);
    }

    private function chart(array $labels, array $datasets, array $meta = []): array
    {
        return ['labels' => array_values($labels), 'datasets' => $datasets, 'meta' => $meta];
    }
}
