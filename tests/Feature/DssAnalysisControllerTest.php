<?php

namespace Tests\Feature;

use App\Models\DssCriterion;
use App\Models\DssRun;
use App\Models\DssSupplierScore;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DssAnalysisControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_bisa_melihat_ringkasan_analisis_dss(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $harga = DssCriterion::factory()->cost()->create(['name' => 'Harga', 'sort_order' => 1, 'weight' => 0.6]);
        $kualitas = DssCriterion::factory()->benefit()->create(['name' => 'Kualitas', 'sort_order' => 2, 'weight' => 0.4]);
        $supplier = Supplier::factory()->create(['name' => 'Pemasok 1']);

        $run = DssRun::create([
            'name' => 'Test',
            'type' => 'saw',
            'status' => 'draft',
        ]);

        DssSupplierScore::create([
            'dss_run_id' => $run->id,
            'supplier_id' => $supplier->id,
            'dss_criterion_id' => $harga->id,
            'score' => 100,
        ]);

        DssSupplierScore::create([
            'dss_run_id' => $run->id,
            'supplier_id' => $supplier->id,
            'dss_criterion_id' => $kualitas->id,
            'score' => 5,
        ]);

        $response = $this->actingAs($admin)->getJson('/admin/dss');

        $response->assertOk();
        $response->assertJsonStructure([
            'saw',
            'restock',
        ]);
        $response->assertJsonStructure(['saw' => ['weights', 'scores', 'ranking', 'matrix', 'normalized', 'weighted'], 'restock' => ['items']]);
    }

    public function test_admin_bisa_menjalankan_dan_menyimpan_analisis_dss_saw(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $harga = DssCriterion::factory()->cost()->create(['sort_order' => 1, 'weight' => 0.5]);
        $kualitas = DssCriterion::factory()->benefit()->create(['sort_order' => 2, 'weight' => 0.5]);
        $supplier = Supplier::factory()->create();

        $run = DssRun::create([
            'name' => 'Skor',
            'type' => 'saw',
            'status' => 'draft',
        ]);

        DssSupplierScore::create([
            'dss_run_id' => $run->id,
            'supplier_id' => $supplier->id,
            'dss_criterion_id' => $harga->id,
            'score' => 150,
        ]);

        DssSupplierScore::create([
            'dss_run_id' => $run->id,
            'supplier_id' => $supplier->id,
            'dss_criterion_id' => $kualitas->id,
            'score' => 4,
        ]);

        $response = $this->actingAs($admin)->postJson('/admin/dss/analisis');

        $response->assertStatus(201);
        $response->assertJsonStructure(['run', 'analysis']);
        $this->assertDatabaseHas('dss_runs', [
            'type' => 'saw',
            'status' => 'completed',
            'created_by' => $admin->id,
        ]);
    }

    public function test_admin_tidak_bisa_simpan_bobot_jika_total_bukan_100_persen(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $harga = DssCriterion::factory()->cost()->create(['sort_order' => 1, 'weight' => 0.5]);
        $kualitas = DssCriterion::factory()->benefit()->create(['sort_order' => 2, 'weight' => 0.5]);

        $response = $this->actingAs($admin)->from(route('admin.dss'))->post(route('admin.dss.weights.store'), [
            'weights' => [
                ['criterion_id' => $harga->id, 'weight_percent' => 40, 'type' => 'cost'],
                ['criterion_id' => $kualitas->id, 'weight_percent' => 40, 'type' => 'benefit'],
            ],
        ]);

        $response->assertRedirect(route('admin.dss'));
        $response->assertSessionHasErrors(['weights']);

        $this->assertEquals(0.5, (float) $harga->fresh()->weight);
        $this->assertEquals(0.5, (float) $kualitas->fresh()->weight);
    }
}
