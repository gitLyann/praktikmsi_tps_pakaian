<?php

namespace Tests\Feature;

use App\Models\DssCriterion;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DssPageRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dss_page_renders_for_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seedDssMinimalData();

        $this->actingAs($admin)
            ->get(route('admin.dss'))
            ->assertOk()
            ->assertSee('Analisis DSS');
    }

    public function test_admin_dss_page_forbidden_for_staff(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->get(route('admin.dss'))->assertForbidden();
    }

    private function seedDssMinimalData(): void
    {
        DssCriterion::query()->create([
            'code' => 'C1',
            'name' => 'Harga',
            'weight' => 0.25,
            'benefit' => false,
            'order' => 1,
        ]);

        Supplier::query()->create([
            'code' => 'SUP-001',
            'name' => 'Supplier A',
            'is_active' => true,
        ]);
    }
}
