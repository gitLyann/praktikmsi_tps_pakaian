<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\EsFilterRequest;
use App\Services\EsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class EsController extends Controller
{
    public function __construct(private readonly EsService $es) {}

    public function index(): View
    {
        return view('admin.es', [
            'title' => 'Dashboard Eksekutif (ES)',
            'sidebar' => true,
            'activeRoute' => 'es',
            'dashboardRoute' => 'admin.dashboard',
            'factors' => $this->es->allExternalFactors(),
            'factorCategories' => $this->factorCategories(),
            'factorImpacts' => $this->factorImpacts(),
            'currentTarget' => $this->es->targetForPeriod(now()->format('Y-m')),
        ]);
    }

    public function summary(EsFilterRequest $request): JsonResponse
    {
        return response()->json($this->es->kpiSummary($request->resolvedRange()));
    }

    public function chart(EsFilterRequest $request, string $name): JsonResponse
    {
        $range = $request->resolvedRange();
        $data = match ($name) {
            'revenue-trend' => $this->es->revenueTrend($range),
            'transaction-trend' => $this->es->transactionTrend($range, $request->input('granularity')),
            'sales-by-category' => $this->es->salesByCategory($range),
            'top-products' => $this->es->topProducts($range),
            'payment-methods' => $this->es->paymentMethods($range),
            'order-status' => $this->es->orderStatus($range),
            'stock-vs-reorder' => $this->es->stockVsReorder()['chart'],
            'supplier-ranking' => $this->es->supplierRanking(),
            'supplier-summary' => $this->es->supplierSummary(),
            default => abort(404),
        };

        return response()->json($data);
    }

    public function alerts(EsFilterRequest $request): JsonResponse
    {
        return response()->json($this->es->alerts($request->resolvedRange()));
    }

    public function integration(EsFilterRequest $request): JsonResponse
    {
        return response()->json($this->es->integration($request->resolvedRange()));
    }

    public function factors(EsFilterRequest $request): JsonResponse
    {
        return response()->json([
            'items' => $this->es->externalFactors($request->resolvedRange()),
        ]);
    }

    public function target(Request $request): JsonResponse
    {
        $period = $request->input('period', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $period)) {
            $period = now()->format('Y-m');
        }

        return response()->json($this->es->revenueTarget($period));
    }

    public function storeTarget(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'revenue_target' => ['required', 'numeric', 'gt:0'],
            'transaction_target' => ['nullable', 'integer', 'min:0'],
            'avg_order_value_target' => ['nullable', 'numeric', 'min:0'],
            'max_cancellation_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $data = $this->es->saveTarget($validated, $request->user()->id);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'data' => $data]);
        }

        return redirect()->route('admin.es')->with('success', 'Target KPI periode '.$validated['period'].' disimpan.');
    }

    public function drilldown(EsFilterRequest $request, string $type): View|JsonResponse
    {
        try {
            $data = $this->es->drilldown($type, $request->resolvedRange());
        } catch (InvalidArgumentException) {
            abort(404);
        }

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        return view('admin.es-drilldown', [
            'title' => 'Rincian Eksekutif - '.$data['title'],
            'sidebar' => true,
            'activeRoute' => 'es',
            'dashboardRoute' => 'admin.dashboard',
            'data' => $data,
        ]);
    }

    /**
     * @return array<string,string>
     */
    private function factorCategories(): array
    {
        return [
            'musim' => 'Musim',
            'libur' => 'Hari Libur',
            'promo' => 'Promo',
            'tren_pasar' => 'Tren Pasar',
            'lainnya' => 'Lainnya',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function factorImpacts(): array
    {
        return [
            'positive' => 'Positif',
            'negative' => 'Negatif',
            'neutral' => 'Netral',
        ];
    }
}
