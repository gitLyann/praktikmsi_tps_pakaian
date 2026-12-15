<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductSupplier;
use App\Models\RestockRequest;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Form staff (pengajuan restock & tambah master produk) menyimpan penawaran
 * pemasok ke tabel product_suppliers.
 */
class StaffSupplierOfferTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $staff = User::factory()->create(['role' => 'staff']);

        \DB::table('employees')->insert([
            'user_id' => $staff->id,
            'name' => $staff->name,
            'position' => 'Kasir',
        ]);

        return $staff;
    }

    private function product(): Product
    {
        $categoryId = \DB::table('categories')->insertGetId([
            'name' => 'Kaos',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Product::create([
            'category_id' => $categoryId,
            'name' => 'Kaos Polos',
            'type' => 'Kaos',
            'price' => 50000,
            'stock' => 2,
        ]);
    }

    public function test_pengajuan_restock_menyimpan_penawaran_pemasok(): void
    {
        $staff = $this->staff();
        $product = $this->product();
        $supplier = Supplier::factory()->create(['name' => 'Konveksi Aktif', 'is_active' => true]);
        ProductSupplier::create([
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'price' => 30000,
            'min_order_qty' => 10,
            'lead_time_days' => 7,
            'is_preferred' => false,
        ]);

        $response = $this->actingAs($staff)->post(route('staff.restock.store'), [
            'product_id' => $product->id,
            'jumlah_restock' => 30,
            'supplier_id' => $supplier->id,
            'supplier_price' => 35000,
            'supplier_lead_time_days' => 12,
            'supplier_min_order_qty' => 25,
            'supplier_price_note' => 'Harga naik musiman',
        ]);

        $response->assertRedirect(route('staff.dashboard').'#pengajuan-restock');
        $response->assertSessionHas('success');

        $request = RestockRequest::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(30, $request->jumlah_restock);
        $this->assertSame('pending', $request->status);
        $this->assertSame(35000.0, (float) $request->supplier_unit_cost);
        $this->assertSame(30000.0, (float) $request->standard_unit_cost);
        $this->assertSame(12, (int) $request->supplier_lead_time_days);
        $this->assertSame('Harga naik musiman', $request->supplier_price_note);

        $offer = ProductSupplier::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->firstOrFail();

        // Harga master (standar) tidak ditimpa oleh harga aktual pengajuan; snapshot ada di restock_requests.
        $this->assertSame(30000.0, (float) $offer->price);
        $this->assertSame(12, $offer->lead_time_days);
        $this->assertSame(25, $offer->min_order_qty);
        $this->assertFalse((bool) $offer->is_preferred);
    }

    public function test_penawaran_pemasok_diperbarui_bukan_ditambahkan_ganda(): void
    {
        $staff = $this->staff();
        $product = $this->product();
        $supplier = Supplier::factory()->create(['is_active' => true]);
        ProductSupplier::create([
            'product_id' => $product->id,
            'supplier_id' => $supplier->id,
            'price' => 30000,
            'min_order_qty' => 10,
            'lead_time_days' => 7,
            'is_preferred' => false,
        ]);

        $payload = [
            'product_id' => $product->id,
            'jumlah_restock' => 10,
            'supplier_id' => $supplier->id,
            'supplier_price' => 28000,
            'supplier_lead_time_days' => 5,
            'supplier_min_order_qty' => 10,
            'supplier_price_note' => 'Negosiasi ulang',
        ];

        $this->actingAs($staff)->post(route('staff.restock.store'), $payload)->assertRedirect();

        $payload['supplier_price'] = 27000;
        $payload['supplier_lead_time_days'] = 4;
        $this->actingAs($staff)->post(route('staff.restock.store'), $payload)->assertRedirect();

        $this->assertSame(1, ProductSupplier::where('product_id', $product->id)->count());

        $offer = ProductSupplier::where('product_id', $product->id)->firstOrFail();
        // Master price tetap (standar) karena form baru menyimpan harga aktual sebagai snapshot.
        $this->assertSame(30000.0, (float) $offer->price);
        $this->assertSame(4, $offer->lead_time_days);
        $this->assertSame(2, RestockRequest::count());
    }

    public function test_tambah_master_produk_menyimpan_penawaran_pemasok(): void
    {
        $staff = $this->staff();
        $supplier = Supplier::factory()->create(['is_active' => true]);

        $this->actingAs($staff)->post(route('staff.products.store'), [
            'category' => 'Outerwear',
            'name' => 'Jaket Bomber',
            'type' => 'Atasan',
            'price' => 250000,
            'supplier_id' => $supplier->id,
            'supplier_price' => 180000,
            'supplier_lead_time_days' => 14,
            'supplier_min_order_qty' => 30,
        ])->assertRedirect();

        $product = Product::where('name', 'Jaket Bomber')->firstOrFail();

        $offer = ProductSupplier::where('product_id', $product->id)
            ->where('supplier_id', $supplier->id)
            ->firstOrFail();

        $this->assertSame(180000.0, (float) $offer->price);
        $this->assertSame(14, $offer->lead_time_days);
        $this->assertSame(30, $offer->min_order_qty);
    }

    public function test_tanpa_supplier_tidak_ada_relasi_penawaran_yang_dibuat(): void
    {
        $staff = $this->staff();
        $product = $this->product();

        $this->actingAs($staff)->post(route('staff.restock.store'), [
            'product_id' => $product->id,
            'jumlah_restock' => 8,
        ])->assertRedirect();

        $this->assertSame(0, ProductSupplier::count());

        $request = RestockRequest::latest('id')->firstOrFail();
        $this->assertNull($request->supplier_id);
    }

    public function test_dropdown_pemasok_hanya_menampilkan_pemasok_aktif(): void
    {
        $staff = $this->staff();
        $aktif = Supplier::factory()->create(['name' => 'Konveksi Aktif', 'is_active' => true]);
        Supplier::factory()->create(['name' => 'Konveksi Nonaktif', 'is_active' => false]);

        $html = $this->actingAs($staff)->get(route('staff.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('name="supplier_id"', $html);
        $this->assertStringContainsString('Konveksi Aktif', $html);
        $this->assertStringNotContainsString('Konveksi Nonaktif', $html);

        // Link ke Master Supplier tersedia di kedua form.
        $this->assertStringContainsString(route('supplier.master'), $html);
        $this->assertStringContainsString('Tambah di Master Supplier', $html);
        $this->assertStringContainsString('Harga Beli (Rp)', $html);
        $this->assertStringContainsString('Lead Time (hari)', $html);
        $this->assertStringContainsString('Minimal Order (pcs)', $html);
        $this->assertStringContainsString('value="'.$aktif->id.'"', $html);
    }

    public function test_supplier_tidak_aktif_menolak_pengajuan_restock(): void
    {
        $staff = $this->staff();
        $product = $this->product();
        $supplier = Supplier::factory()->create(['is_active' => false]);

        $this->actingAs($staff)->post(route('staff.restock.store'), [
            'product_id' => $product->id,
            'jumlah_restock' => 5,
            'supplier_id' => $supplier->id,
        ])->assertSessionHasErrors('supplier_id');

        $this->assertSame(0, ProductSupplier::count());
    }
}
