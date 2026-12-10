<?php

namespace Tests\Feature;

use App\Models\DssCriterion;
use App\Models\DssRun;
use App\Models\DssSupplierScore;
use App\Models\Supplier;
use App\Services\SawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Alur lengkap SAW memakai data di database.
 */
class DssPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_alur_saw_memberi_peringkat_pemasok_dan_skor_v(): void
    {
        $harga = DssCriterion::factory()->cost()->create(['code' => 'harga', 'sort_order' => 1, 'weight' => 0.60]);
        $kualitas = DssCriterion::factory()->benefit()->create(['code' => 'kualitas', 'sort_order' => 2, 'weight' => 0.40]);

        $run = DssRun::create([
            'name' => 'Run SAW Uji',
            'type' => 'saw',
            'status' => 'draft',
            'criteria_count' => 2,
        ]);

        $baik = Supplier::factory()->create(['name' => 'Pemasok Baik']);
        $sedang = Supplier::factory()->create(['name' => 'Pemasok Sedang']);
        $buruk = Supplier::factory()->create(['name' => 'Pemasok Buruk']);

        // harga cost (lebih kecil lebih baik), kualitas benefit (lebih besar lebih baik)
        $profiles = [
            [$baik, [100, 90]],
            [$sedang, [120, 70]],
            [$buruk, [150, 50]],
        ];

        foreach ($profiles as [$supplier, [$hargaScore, $kualitasScore]]) {
            foreach ([[$harga, $hargaScore], [$kualitas, $kualitasScore]] as [$criterion, $score]) {
                DssSupplierScore::create([
                    'dss_run_id' => $run->id,
                    'supplier_id' => $supplier->id,
                    'dss_criterion_id' => $criterion->id,
                    'score' => $score,
                    'weight' => $criterion->weight,
                ]);
            }
        }

        $result = app(SawService::class)->calculate(
            [
                $baik->id => [$harga->id => 100, $kualitas->id => 90],
                $sedang->id => [$harga->id => 120, $kualitas->id => 70],
                $buruk->id => [$harga->id => 150, $kualitas->id => 50],
            ],
            [$harga->id => 0.6, $kualitas->id => 0.4],
            [$harga->id => 'cost', $kualitas->id => 'benefit']
        );

        $this->assertSame($baik->id, $result['ranking'][0]);
        $this->assertSame($buruk->id, $result['ranking'][2]);
        $this->assertSame(1, $result['scores'][$baik->id]['rank']);
        $this->assertGreaterThan($result['scores'][$sedang->id]['score'], $result['scores'][$baik->id]['score']);
        $this->assertGreaterThan($result['scores'][$buruk->id]['score'], $result['scores'][$sedang->id]['score']);
    }
}
