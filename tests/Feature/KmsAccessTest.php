<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KmsAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_view_kms_page_without_admin_manage_links(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $response = $this->actingAs($staff)->get(route('staff.kms.index'));

        $response->assertOk()
            ->assertSee('Pusat Pengetahuan')
            ->assertDontSee(route('admin.kms'), false)
            ->assertDontSee('Kelola Pengetahuan');
    }

    public function test_staff_cannot_access_admin_kms_routes(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->get(route('admin.kms'))->assertStatus(403);
        $this->actingAs($staff)->get(route('admin.kms.feedback'))->assertStatus(403);
    }

    public function test_admin_can_access_admin_kms_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.kms'))->assertOk()->assertSee('Kelola Pengetahuan');
    }
}
