<?php

namespace Database\Seeders;

use App\Models\DssCriterion;
use App\Models\DssRun;
use App\Models\DssSupplierScore;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Seeder skor penilaian pemasok untuk demo analisis SAW.
 */
class DssScoreSeeder extends Seeder
{
    private const RUN_NAME = 'Penilaian Pemasok Demo';

    public function run(): void
    {
        $suppliers = Supplier::query()->with('productSuppliers')->orderBy('id')->get();
        $criteria = DssCriterion::query()->orderBy('sort_order')->get();

        if ($suppliers->isEmpty() || $criteria->isEmpty()) {
            $this->command?->warn('Pemasok atau kriteria belum ada, skor demo dilewati.');

            return;
        }

        $run = DssRun::updateOrCreate(
            ['name' => self::RUN_NAME, 'type' => 'saw'],
            [
                'status' => 'draft',
                'criteria_count' => $criteria->count(),
            ]
        );

        $weights = $this->normalizedWeights($criteria);
        $saved = 0;

        foreach ($suppliers as $supplier) {
            $scores = $this->scoresFor($supplier);

            foreach ($criteria as $criterion) {
                DssSupplierScore::updateOrCreate(
                    [
                        'dss_run_id' => $run->id,
                        'supplier_id' => $supplier->id,
                        'dss_criterion_id' => $criterion->id,
                    ],
                    [
                        'score' => $scores[$criterion->code] ?? 0,
                        'weight' => $weights[$criterion->id] ?? 0,
                    ]
                );

                $saved++;
            }
        }

        $this->command?->info('Skor demo tersimpan: '.$saved.' baris pada run #'.$run->id.'.');
    }

    /**
     * @param  Collection<int, DssCriterion>  $criteria
     * @return array<int, float>
     */
    private function normalizedWeights($criteria): array
    {
        $weights = [];
        foreach ($criteria as $criterion) {
            $weights[$criterion->id] = $criterion->weight !== null ? (float) $criterion->weight : 0.0;
        }

        $total = array_sum($weights);
        if ($total <= 0.0) {
            $equal = $criteria->count() > 0 ? 1.0 / $criteria->count() : 0.0;
            foreach ($criteria as $criterion) {
                $weights[$criterion->id] = $equal;
            }

            return $weights;
        }

        foreach ($weights as $id => $weight) {
            $weights[$id] = $weight / $total;
        }

        return $weights;
    }

    /**
     * Nilai mentah tiap kriteria untuk satu pemasok.
     *
     * @return array<string, float>
     */
    private function scoresFor(Supplier $supplier): array
    {
        $prices = $supplier->productSuppliers->pluck('price')->filter(fn ($price): bool => $price > 0);
        $averagePrice = $prices->isEmpty() ? 100000.0 : (float) $prices->avg();

        $rating = ((float) $supplier->rating / 5) * 100;

        return [
            'harga' => round($averagePrice, 2),
            'kualitas' => round(min(100, $rating + 5), 2),
            'lead_time' => (float) $supplier->lead_time_days,
            'reputasi' => round($rating, 2),
            'moq' => (float) $supplier->min_order_qty,
            'layanan' => round(max(0, $rating - 3), 2),
        ];
    }
}
