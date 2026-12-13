<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MainPagesRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_pages_render(): void
    {
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $category = Category::create(['name' => 'Kaos']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Kaos Render',
            'price' => 50000,
            'stock' => 5,
        ]);

        $this->actingAs($customer)->get(route('toko.index'))->assertOk();
        $this->actingAs($customer)->get(route('toko.favorit'))->assertOk();
        $this->actingAs($customer)->get(route('toko.cart'))->assertOk();
        $this->actingAs($customer)->get(route('toko.pesanan'))->assertOk();
        $this->actingAs($customer)->get(route('toko.show', $product))->assertOk();
        $this->actingAs($customer)->get(route('kms.help'))->assertOk();
    }

    public function test_staff_pages_render(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->get(route('staff.dashboard'))->assertOk();
        $this->actingAs($staff)->get(route('staff.dss'))->assertOk();
        $this->actingAs($staff)->get(route('staff.transaksi'))->assertOk();
        $this->actingAs($staff)->get(route('materi.peta'))->assertOk();
        $this->actingAs($staff)->get(route('supplier.master'))->assertOk();
        $this->actingAs($staff)->get(route('staff.kms.index'))->assertOk();
    }

    public function test_admin_pages_render(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.dss'))->assertOk();
        $this->actingAs($admin)->get(route('admin.es'))->assertOk();
        $this->actingAs($admin)->get(route('admin.eis'))->assertOk();
        $this->actingAs($admin)->get(route('materi.peta'))->assertOk();
        $this->actingAs($admin)->get(route('admin.kms'))->assertOk();
    }

    public function test_logout_works_for_all_roles(): void
    {
        foreach (['pelanggan', 'staff', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $response = $this->actingAs($user)->post(route('logout'));

            $response->assertRedirect(route('landing'));
            $this->assertGuest();
        }
    }
}
