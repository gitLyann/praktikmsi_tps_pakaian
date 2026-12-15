<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\RestockRequest;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestockAutoFillTest extends TestCase
{
    use RefreshDatabase;

    private function makeStaff(): User
    {
        $staff = User::factory()->create(['role' => 'staff']);
        Employee::create(['user_id' => $staff->id, 'name' => $staff->name, 'position' => 'Kasir']);

        return $staff;
    }

    private function makeProduct(string $name = 'Kaos Polo', int $stock = 2): Product
    {
        $categoryId = DB::table('categories')->insertGetId([
            'name' => 'Kaos',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Product::create([
            'category_id' => $categoryId,
            'name' => $name,
            'type' => 'Kaos',
            'price' => 50000,
            'stock' => $stock,
        ]);
    }

    public function test_options_endpoint_hanya_mengembalikan_pemasok_yang_menjual_produk(): void
    {
        $staff = $this->makeStaff();
        $productA = $this->makeProduct('Produk A');
        $productB = $this->makeProduct('Produk B');
        $supplierA = Supplier::factory()->create(['name' => 'Supplier A', 'is_active' => true]);
        $supplierB = Supplier::factory()->create(['name' => 'Supplier B', 'is_active' => true]);
        $supplierC = Supplier::factory()->create(['name' => 'Supplier C', 'is_active' => true]);

        ProductSupplier::create([
            'product_id' => $productA->id,
            'supplier_id' => $supplierA->id,
            'price' => 10000,
            'min_order_qty' => 10,
            'lead_time_days' => 3,
            'is_preferred' => true,
        ]);
        ProductSupplier::create([
            'product_id' => $productA->id,
            'supplier_id' => $supplierB->id,
            'price' => 12000,
            'min_order_qty' => 5,
            'lead_time_days' => 5,
            'is_preferred' => false,
        ]);
        ProductSupplier::create([
            'product_id' => $productB->id,
            'supplier_id' => $supplierC->id,
            'price' => 9000,
            'min_order_qty' => 1,
            'lead_time_days' => 2,
            'is_preferred' => false,
        ]);

        $response = $this->actingAs($staff)->getJson(route('staff.restock.options', $productA));

        $response->assertOk();
        $response->assertJsonCount(2, 'suppliers');
        $response->assertJsonFragment(['name' => 'Supplier A', 'unit_cost' => 10000.0, 'lead_time_days' => 3]);
        $response->assertJsonFragment(['name' => 'Supplier B', 'unit_cost' => 12000.0, 'lead_time_days' => 5]);
        $response->assertJsonMissing(['name' => 'Supplier C']);
        $this->assertSame($supplierA->id, $response->json('recommended_supplier_id'));
    }

    public function test_submit_menyimpan_snapshot_supplier_harga_lead_time_dan_jumlah(): void
    {
        $staff = $this->makeStaff();
        $product = $this->makeProduct();
        $supplier = Supplier::factory()->create(['is_active' => true]);
        ProductSupplier::create([
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'price' => 15000,
            'min_order_qty' => 10,
            'lead_time_days' => 7,
            'is_preferred' => true,
        ]);

        $response = $this->actingAs($staff)->post(route('staff.restock.store'), [
            'product_id' => $product->id,
            'jumlah_restock' => 20,
            'supplier_id' => $supplier->id,
            'supplier_price' => 15000,
            'supplier_lead_time_days' => 7,
            'supplier_min_order_qty' => 10,
        ]);

        $response->assertRedirect(route('staff.dashboard').'#pengajuan-restock');
        $request = RestockRequest::query()->latest('id')->firstOrFail();
        $this->assertSame($supplier->id, $request->supplier_id);
        $this->assertSame(20, $request->jumlah_restock);
        $this->assertSame(15000.0, (float) $request->supplier_unit_cost);
        $this->assertSame(7, (int) $request->supplier_lead_time_days);
        $this->assertSame(15000.0, (float) $request->standard_unit_cost);
        $this->assertNull($request->supplier_price_note);
    }

    public function test_harga_diubah_dari_standar_wajib_catatan_alasan(): void
    {
        $staff = $this->makeStaff();
        $product = $this->makeProduct();
        $supplier = Supplier::factory()->create(['is_active' => true]);
        ProductSupplier::create([
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'price' => 15000,
            'min_order_qty' => 10,
            'lead_time_days' => 7,
            'is_preferred' => false,
        ]);

        $response = $this->from(route('staff.dashboard'))->actingAs($staff)->post(route('staff.restock.store'), [
            'product_id' => $product->id,
            'jumlah_restock' => 10,
            'supplier_id' => $supplier->id,
            'supplier_price' => 17000,
            'supplier_lead_time_days' => 7,
            'supplier_min_order_qty' => 10,
            'supplier_price_note' => '',
        ]);

        $response->assertRedirect(route('staff.dashboard'));
        $response->assertSessionHasErrors('supplier_price_note');
        $this->assertDatabaseCount('restock_requests', 0);
    }

    public function test_harga_diubah_dengan_catatan_tersimpan_dan_snapshot_standar_ikut_tersimpan(): void
    {
        $staff = $this->makeStaff();
        $product = $this->makeProduct();
        $supplier = Supplier::factory()->create(['is_active' => true]);
        ProductSupplier::create([
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'price' => 15000,
            'min_order_qty' => 10,
            'lead_time_days' => 7,
            'is_preferred' => false,
        ]);

        $this->actingAs($staff)->post(route('staff.restock.store'), [
            'product_id' => $product->id,
            'jumlah_restock' => 10,
            'supplier_id' => $supplier->id,
            'supplier_price' => 17000,
            'supplier_lead_time_days' => 8,
            'supplier_min_order_qty' => 10,
            'supplier_price_note' => 'Harga naik karena bahan baku.',
        ])->assertRedirect(route('staff.dashboard').'#pengajuan-restock');

        $request = RestockRequest::query()->latest('id')->firstOrFail();
        $this->assertSame(17000.0, (float) $request->supplier_unit_cost);
        $this->assertSame(15000.0, (float) $request->standard_unit_cost);
        $this->assertSame(8, (int) $request->supplier_lead_time_days);
        $this->assertSame('Harga naik karena bahan baku.', $request->supplier_price_note);
    }

    public function test_supplier_harus_menjual_produk_yang_dipilih(): void
    {
        $staff = $this->makeStaff();
        $product = $this->makeProduct();
        $supplier = Supplier::factory()->create(['is_active' => true]);

        $response = $this->from(route('staff.dashboard'))->actingAs($staff)->post(route('staff.restock.store'), [
            'product_id' => $product->id,
            'jumlah_restock' => 10,
            'supplier_id' => $supplier->id,
            'supplier_price' => 10000,
            'supplier_lead_time_days' => 7,
        ]);

        $response->assertRedirect(route('staff.dashboard'));
        $response->assertSessionHasErrors('supplier_id');
        $this->assertDatabaseCount('restock_requests', 0);
    }

    public function test_approval_menyimpan_cost_price_produk_bila_belum_ada(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = $this->makeStaff();
        $product = $this->makeProduct();
        $supplier = Supplier::factory()->create(['is_active' => true]);
        $employeeId = Employee::where('user_id', $staff->id)->value('id');

        $request = RestockRequest::create([
            'product_id' => $product->id,
            'employee_id' => $employeeId,
            'jumlah_restock' => 5,
            'status' => 'pending',
            'supplier_id' => $supplier->id,
            'supplier_unit_cost' => 14500,
            'supplier_lead_time_days' => 6,
            'standard_unit_cost' => 14000,
        ]);

        $this->actingAs($admin)->put(route('admin.restock.update', $request->id), ['status' => 'approved'])
            ->assertRedirect(route('admin.dashboard').'#persetujuan-restock');

        $product->refresh();
        $this->assertSame(7, $product->stock);
        $this->assertSame(14500.0, (float) $product->cost_price);
    }

    public function test_halaman_approval_menampilkan_harga_total_lead_time_eta_dan_selisih(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = $this->makeStaff();
        $product = $this->makeProduct();
        $supplier = Supplier::factory()->create(['name' => 'PT Sumber', 'is_active' => true]);
        $employeeId = Employee::where('user_id', $staff->id)->value('id');

        RestockRequest::create([
            'product_id' => $product->id,
            'employee_id' => $employeeId,
            'jumlah_restock' => 10,
            'status' => 'pending',
            'supplier_id' => $supplier->id,
            'supplier_unit_cost' => 17000,
            'supplier_lead_time_days' => 4,
            'standard_unit_cost' => 15000,
            'supplier_price_note' => 'Naik musiman',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Harga Satuan');
        $response->assertSee('Total');
        $response->assertSee('Lead Time / ETA');
        $response->assertSee('Selisih vs Standar');
        $response->assertSee('PT Sumber');
        $response->assertSee('Naik musiman');
        $response->assertSee('Rp 17.000');
        $response->assertSee('Rp 170.000');
    }
}
