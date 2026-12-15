<?php

namespace App\Services;

use App\Models\DssCriterion;
use App\Models\DssRestockRecommendation;
use App\Models\DssRun;
use App\Models\DssSupplierScore;
use App\Models\Employee;
use App\Models\ProductSupplier;
use App\Models\RestockRequest;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Orkestrasi analisis DSS: SAW -> Rekomendasi Restock.
 *
 * Bobot kriteria diambil langsung dari kolom `dss_criteria.weight` (total 100%).
 * Jika bobot kosong, dipakai bobot rata. Perhitungan SAW murni ada di SawService.
 */
class DssAnalysisService
{
    public function __construct(
        private readonly SawService $sawService,
        private readonly RestockRecommendationService $restockService
    ) {}

    /**
     * Kriteria penilaian yang aktif, urut sesuai urutan penilaian.
     *
     * @return Collection<int, DssCriterion>
     */
    public function criteria(): Collection
    {
        return DssCriterion::query()->orderBy('sort_order')->get();
    }

    /**
     * Menjalankan seluruh analisis DSS (SAW).
     *
     * @return array{saw: array, restock: array}
     */
    public function analyze(?int $runId = null): array
    {
        $criteria = $this->criteria();
        $weights = $this->resolveWeights($criteria);

        $runId ??= $this->activeScoringRun()?->id;

        $suppliers = Supplier::query()->orderBy('name')->get();

        $scores = DssSupplierScore::query()
            ->when($runId !== null, fn ($query) => $query->where('dss_run_id', $runId))
            ->whereIn('supplier_id', $suppliers->pluck('id'))
            ->whereIn('dss_criterion_id', $criteria->pluck('id'))
            ->get();

        $saw = $this->buildSawResult($suppliers, $criteria, $weights, $scores);

        $restock = $this->restockService->analyze(
            null,
            RestockRecommendationService::ANALYSIS_DAYS,
            $this->supplierRanking($saw)
        );

        return [
            'saw' => $this->formatSaw($saw, $suppliers, $criteria, $weights),
            'restock' => $this->formatRestock($restock),
        ];
    }

    /**
     * Menyimpan hasil analisis sebagai riwayat run.
     *
     * @param  array{saw: array, restock: array}  $analysis
     */
    public function storeRun(User $user, array $analysis): DssRun
    {
        $saw = $analysis['saw'];

        $run = DB::transaction(function () use ($user, $saw, $analysis) {
            $run = DssRun::create([
                'name' => 'Analisis SAW - '.now()->format('d/m/Y H:i'),
                'type' => 'saw',
                'status' => 'completed',
                'created_by' => $user->id,
                'criteria_count' => count($saw['weights']),
                'payload' => $analysis,
            ]);

            $this->restockService->persist($run, $this->restockAnalysis($analysis['saw']));

            return $run;
        });

        return $run;
    }

    /**
     * Analisis rekomendasi restock (mentah) untuk sebuah hasil SAW.
     *
     * @param  array<string, mixed>  $saw
     * @return array{items: Collection<int, array<string, mixed>>, summary: array<string, mixed>, days: int}
     */
    public function restockAnalysis(array $saw): array
    {
        return $this->restockService->analyze(
            null,
            RestockRecommendationService::ANALYSIS_DAYS,
            $this->supplierRanking($saw)
        );
    }

    /**
     * Run analisis terakhir yang sudah selesai.
     */
    public function latestCompletedRun(): ?DssRun
    {
        return DssRun::query()
            // Kompatibilitas riwayat lama: run DSS sebelum Tahap 2 tersimpan sebagai 'vikor'.
            ->whereIn('type', ['saw', 'vikor'])
            ->where('status', 'completed')
            ->latest()
            ->first();
    }

    /**
     * Jumlah pemasok aktif.
     */
    public function activeSupplierCount(): int
    {
        return Supplier::query()->where('is_active', true)->count();
    }

    /**
     * Data bobot kriteria untuk form SAW.
     *
     * @return array{criteria: array<int, array<string, mixed>>, total_percent: float}
     */
    public function weightForm(): array
    {
        $criteria = $this->criteria();
        $weights = $this->resolveWeights($criteria);

        $list = [];
        $totalPercent = 0.0;

        foreach ($criteria as $criterion) {
            $percent = round(((float) ($weights[$criterion->id] ?? 0.0)) * 100, 2);
            $totalPercent += $percent;
            $list[] = [
                'id' => $criterion->id,
                'code' => $criterion->code,
                'name' => $criterion->name,
                'type' => $criterion->type,
                'weight' => (float) ($weights[$criterion->id] ?? 0.0),
                'weight_percent' => $percent,
            ];
        }

        return ['criteria' => $list, 'total_percent' => round($totalPercent, 2)];
    }

    /**
     * Menyimpan bobot kriteria SAW dari form admin.
     *
     * Input: persen per kriteria dan tipe (benefit/cost). Total wajib 100%.
     *
     * @param  array<int, array{criterion_id: int, weight_percent: float, type?: string}>  $rows
     * @return array{saved: int, weights: array<int, array<string, mixed>>, total_percent: float}
     */
    public function saveWeights(array $rows): array
    {
        $criteria = $this->criteria();
        $ids = $criteria->pluck('id')->all();

        $byId = [];
        foreach ($rows as $row) {
            $id = (int) ($row['criterion_id'] ?? 0);
            if (in_array($id, $ids, true)) {
                $byId[$id] = $row;
            }
        }

        $total = 0.0;
        foreach ($criteria as $criterion) {
            $total += (float) ($byId[$criterion->id]['weight_percent'] ?? 0.0);
        }

        if (abs($total - 100.0) > 0.01) {
            throw ValidationException::withMessages([
                'weights' => 'Total bobot harus 100%. Saat ini '.$this->formatPercent($total).'%.',
            ]);
        }

        DB::transaction(function () use ($criteria, $byId): void {
            foreach ($criteria as $criterion) {
                $row = $byId[$criterion->id] ?? [];
                $percent = (float) ($row['weight_percent'] ?? 0.0);
                $type = ($row['type'] ?? $criterion->type) === 'cost' ? 'cost' : 'benefit';

                $criterion->update([
                    'weight' => round($percent / 100, 6),
                    'type' => $type,
                ]);
            }
        });

        $fresh = $this->criteria();
        $weights = $this->resolveWeights($fresh);
        $result = [];

        foreach ($fresh as $criterion) {
            $result[] = [
                'criterion_id' => $criterion->id,
                'code' => $criterion->code,
                'name' => $criterion->name,
                'type' => $criterion->type,
                'weight' => round((float) ($weights[$criterion->id] ?? 0.0), 6),
            ];
        }

        return [
            'saved' => $fresh->count(),
            'weights' => $result,
            'total_percent' => round($total, 2),
        ];
    }

    /**
     * Membuat pengajuan restock dari rekomendasi DSS untuk satu produk.
     *
     * @param  int  $quantity  Jumlah restock; null memakai saran dari DSS.
     */
    public function restockRequestFor(int $productId, User $actor, ?int $quantity = null): ?RestockRequest
    {
        $analysis = $this->analyze();

        $item = collect($analysis['restock']['items'])->firstWhere('product_id', $productId);

        if ($item === null) {
            return null;
        }

        return DB::transaction(function () use ($actor, $analysis, $productId, $item, $quantity) {
            $run = $this->latestCompletedRun() ?? $this->storeRun($actor, $analysis);

            $this->restockService->persist($run, $this->restockAnalysis($analysis['saw']));

            $recommendation = DssRestockRecommendation::query()
                ->where('dss_run_id', $run->id)
                ->where('product_id', $productId)
                ->first();

            $catatan = 'Diajukan dari rekomendasi DSS (reorder point: '.$item['reorder_point']
                .', safety stock: '.$item['safety_stock'].', rata-rata penjualan: '
                .$item['avg_daily_sales'].'/hari).';

            if ($recommendation !== null) {
                $restockRequest = $this->restockService->toRestockRequest(
                    $recommendation,
                    $this->employeeIdFor($actor),
                    $catatan
                );
            } else {
                $offer = null;
                if ($item['supplier_id']) {
                    $offer = ProductSupplier::query()
                        ->where('product_id', $productId)
                        ->where('supplier_id', $item['supplier_id'])
                        ->first();
                }

                $standard = $offer ? (float) $offer->price : null;
                $leadTime = $offer?->lead_time_days ?? $item['lead_time_days'] ?? null;

                $restockRequest = RestockRequest::create([
                    'product_id' => $productId,
                    'employee_id' => $this->employeeIdFor($actor),
                    'jumlah_restock' => max(1, (int) $item['recommended_qty']),
                    'status' => 'pending',
                    'catatan' => $catatan,
                    'supplier_id' => $item['supplier_id'],
                    'dss_run_id' => $run->id,
                    'supplier_unit_cost' => $standard,
                    'standard_unit_cost' => $standard,
                    'supplier_lead_time_days' => $leadTime ? (int) $leadTime : null,
                ]);
            }

            if ($quantity !== null && $quantity > 0) {
                $restockRequest->update(['jumlah_restock' => $quantity]);
            }

            return $restockRequest;
        });
    }

    /**
     * Id employee sebagai penanggung jawab pengajuan restock.
     *
     * Dipakai employee milik user bila ada, lalu employee pertama yang tersedia.
     * Employee baru dibuat bila tabel masih kosong supaya pengajuan tetap bisa
     * disimpan (kolom `restock_requests.employee_id` tidak boleh null).
     */
    private function employeeIdFor(User $user): int
    {
        $employeeId = $user->employee?->id;

        if ($employeeId !== null) {
            return (int) $employeeId;
        }

        $fallback = Employee::query()->min('id');

        if ($fallback !== null) {
            return (int) $fallback;
        }

        return (int) Employee::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'position' => 'Staff',
        ])->id;
    }

    /**
     * Menyimpan skor penilaian pemasok pada run penilaian aktif.
     *
     * @param  array<int, array{supplier_id: int, criterion_id: int, score: float}>  $scores
     * @return array{run: DssRun, saved: int}
     */
    public function saveScores(array $scores, User $user): array
    {
        $criteria = $this->criteria();
        $weights = $this->resolveWeights($criteria);

        return DB::transaction(function () use ($user, $criteria, $scores, $weights) {
            $run = $this->activeScoringRun();

            if ($run === null) {
                $run = DssRun::create([
                    'name' => 'Penilaian Pemasok',
                    'type' => 'saw',
                    'status' => 'draft',
                    'created_by' => $user->id,
                    'criteria_count' => $criteria->count(),
                ]);
            }

            $saved = 0;

            foreach ($scores as $score) {
                DssSupplierScore::updateOrCreate(
                    [
                        'dss_run_id' => $run->id,
                        'supplier_id' => $score['supplier_id'],
                        'dss_criterion_id' => $score['criterion_id'],
                    ],
                    [
                        'score' => (float) $score['score'],
                        'weight' => (float) ($weights[$score['criterion_id']] ?? 0.0),
                    ]
                );

                $saved++;
            }

            return ['run' => $run, 'saved' => $saved];
        });
    }

    /**
     * Kriteria penilaian beserta bobot SAW-nya.
     *
     * @return array<int, array<string, mixed>>
     */
    public function criteriaWithWeights(): array
    {
        $criteria = $this->criteria();
        $weights = $this->resolveWeights($criteria);

        $result = [];

        foreach ($criteria as $criterion) {
            $weight = (float) ($weights[$criterion->id] ?? 0.0);
            $result[] = [
                'criterion_id' => $criterion->id,
                'code' => $criterion->code,
                'name' => $criterion->name,
                'type' => $criterion->type,
                'weight' => round($weight, 6),
                'weight_percent' => round($weight * 100, 2),
            ];
        }

        return $result;
    }

    /**
     * Run penilaian yang sedang dipakai staff (status draft).
     */
    public function activeScoringRun(): ?DssRun
    {
        return DssRun::query()
            // Kompatibilitas riwayat lama: run draft lama bisa bertipe 'vikor'.
            ->whereIn('type', ['saw', 'vikor'])
            ->where('status', 'draft')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Daftar pemasok beserta skor penilaian per kriteria.
     *
     * @return array<int, array<string, mixed>>
     */
    public function suppliersWithScores(?int $runId = null): array
    {
        $criteria = $this->criteria();
        $suppliers = Supplier::query()->orderBy('name')->get();
        $runId ??= $this->activeScoringRun()?->id;

        $scores = DssSupplierScore::query()
            ->when($runId !== null, fn ($query) => $query->where('dss_run_id', $runId))
            ->whereIn('supplier_id', $suppliers->pluck('id'))
            ->whereIn('dss_criterion_id', $criteria->pluck('id'))
            ->get();

        $lookup = [];
        foreach ($scores as $score) {
            $lookup[$score->supplier_id][$score->dss_criterion_id] = (float) $score->score;
        }

        $result = [];

        foreach ($suppliers as $supplier) {
            $row = [
                'supplier_id' => $supplier->id,
                'supplier_name' => $supplier->name,
                'code' => $supplier->code,
                'lead_time_days' => $supplier->lead_time_days,
                'min_order_qty' => $supplier->min_order_qty,
                'rating' => $supplier->rating,
                'scores' => [],
            ];

            foreach ($criteria as $criterion) {
                $row['scores'][] = [
                    'criterion_id' => $criterion->id,
                    'code' => $criterion->code,
                    'name' => $criterion->name,
                    'type' => $criterion->type,
                    'score' => $lookup[$supplier->id][$criterion->id] ?? null,
                ];
            }

            $result[] = $row;
        }

        return $result;
    }

    /**
     * Memetakan id pemasok ke peringkat (1 = terbaik).
     *
     * @param  array{ranking: array<int, int|string>}  $saw
     * @return array<int, int>
     */
    private function supplierRanking(array $saw): array
    {
        $ranking = [];

        foreach ($saw['ranking'] as $index => $supplierId) {
            $ranking[(int) $supplierId] = $index + 1;
        }

        return $ranking;
    }

    /**
     * @param  Collection<int, DssCriterion>  $criteria
     * @return array<int, float>
     */
    private function resolveWeights(Collection $criteria): array
    {
        $weights = [];
        foreach ($criteria as $criterion) {
            $weights[$criterion->id] = $criterion->weight !== null ? (float) $criterion->weight : 0.0;
        }

        $total = array_sum($weights);
        if ($total <= 0.0) {
            $count = max($criteria->count(), 1);
            foreach ($criteria as $criterion) {
                $weights[$criterion->id] = 1.0 / $count;
            }

            return $weights;
        }

        foreach ($weights as $id => $weight) {
            $weights[$id] = $weight / $total;
        }

        return $weights;
    }

    /**
     * @param  Collection<int, Supplier>  $suppliers
     * @param  Collection<int, DssCriterion>  $criteria
     * @param  array<int, float>  $weights
     * @param  Collection<int, DssSupplierScore>  $scores
     * @return array<string, mixed>
     */
    private function buildSawResult(Collection $suppliers, Collection $criteria, array $weights, Collection $scores): array
    {
        $types = [];
        foreach ($criteria as $criterion) {
            $types[$criterion->id] = $criterion->type;
        }

        $lookup = [];
        foreach ($scores as $score) {
            $lookup[$score->supplier_id][$score->dss_criterion_id] = (float) $score->score;
        }

        $matrix = [];
        foreach ($suppliers as $supplier) {
            foreach ($criteria as $criterion) {
                $matrix[$supplier->id][$criterion->id] = (float) ($lookup[$supplier->id][$criterion->id] ?? 0.0);
            }
        }

        return $this->sawService->calculate($matrix, $weights, $types);
    }

    /**
     * @param  array<string, mixed>  $saw
     * @param  Collection<int, Supplier>  $suppliers
     * @param  Collection<int, DssCriterion>  $criteria
     * @param  array<int, float>  $weights
     * @return array<string, mixed>
     */
    private function formatSaw(array $saw, Collection $suppliers, Collection $criteria, array $weights): array
    {
        $names = $suppliers->pluck('name', 'id');

        $weightRows = [];
        foreach ($criteria as $criterion) {
            $weight = (float) ($weights[$criterion->id] ?? 0.0);
            $weightRows[] = [
                'criterion_id' => $criterion->id,
                'code' => $criterion->code,
                'name' => $criterion->name,
                'type' => $criterion->type,
                'weight' => round($weight, 6),
                'weight_percent' => round($weight * 100, 2),
            ];
        }

        $matrixRows = [];
        $normalizedRows = [];
        $weightedRows = [];
        foreach ($suppliers as $supplier) {
            $supplierId = $supplier->id;
            $matrixRows[] = [
                'supplier_id' => $supplierId,
                'supplier_name' => $supplier->name,
                'values' => $saw['matrix'][$supplierId] ?? [],
            ];
            $normalizedRows[] = [
                'supplier_id' => $supplierId,
                'supplier_name' => $supplier->name,
                'values' => $saw['normalized'][$supplierId] ?? [],
            ];
            $weightedRows[] = [
                'supplier_id' => $supplierId,
                'supplier_name' => $supplier->name,
                'values' => $saw['weighted'][$supplierId] ?? [],
            ];
        }

        $scores = [];
        foreach ($saw['scores'] as $supplierId => $score) {
            $scores[] = [
                'supplier_id' => (int) $supplierId,
                'supplier_name' => $names[$supplierId] ?? 'Pemasok #'.$supplierId,
                'rank' => (int) $score['rank'],
                'score' => (float) $score['score'],
                'is_best' => (int) $score['rank'] === 1,
            ];
        }

        usort($scores, fn (array $a, array $b) => $a['rank'] <=> $b['rank']);

        $best = $scores[0] ?? null;

        return [
            'method' => 'SAW',
            'weights' => $weightRows,
            'matrix' => $matrixRows,
            'normalized' => $normalizedRows,
            'weighted' => $weightedRows,
            'ranking' => array_values($saw['ranking']),
            'best_id' => $best['supplier_id'] ?? null,
            'best_name' => $best['supplier_name'] ?? null,
            'scores' => $scores,
        ];
    }

    private function formatPercent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    /**
     * Menyusun ringkasan rekomendasi restock.
     *
     * @param  array{items: Collection<int, array<string, mixed>>, summary: array<string, mixed>}  $restock
     * @return array<string, mixed>
     */
    private function formatRestock(array $restock): array
    {
        $items = [];

        foreach ($restock['items'] as $item) {
            $items[] = [
                'product_id' => $item['product']->id,
                'product_name' => $item['product']->name,
                'supplier_id' => $item['supplier']?->id,
                'supplier_name' => $item['supplier']?->name,
                'current_stock' => $item['current_stock'],
                'quantity_sold' => $item['quantity_sold'],
                'avg_daily_sales' => $item['avg_daily_sales'],
                'lead_time_days' => $item['lead_time_days'],
                'min_order_qty' => $item['min_order_qty'],
                'safety_stock' => $item['safety_stock'],
                'reorder_point' => $item['reorder_point'],
                'recommended_qty' => $item['recommended_qty'],
                'unit_price' => $item['unit_price'],
                'estimated_cost' => $item['estimated_cost'],
                'needs_restock' => $item['needs_restock'],
            ];
        }

        return array_merge($restock['summary'], [
            'generated_at' => $restock['generated_at'],
            'days' => $restock['days'],
            'items' => $items,
        ]);
    }
}
