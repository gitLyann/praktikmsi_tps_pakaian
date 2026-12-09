<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\TransactionPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MateriAndTransaksiTest extends TestCase
{
    use RefreshDatabase;

    public function test_peta_materi_bisa_diakses_staff_dan_admin(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($staff)->get(route('materi.peta'))->assertOk()->assertSee('Peta Materi');
        $this->actingAs($admin)->get(route('materi.peta'))->assertOk()->assertSee('Peta Materi');
    }

    public function test_peta_materi_menolak_pelanggan(): void
    {
        $pelanggan = User::factory()->create(['role' => 'pelanggan']);

        $this->actingAs($pelanggan)->get(route('materi.peta'))->assertForbidden();
    }

    public function test_transaksi_tps_bisa_diakses_staff_dan_admin(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($staff)->get(route('staff.transaksi'))->assertOk()->assertSee('Transaksi Penjualan');
        $this->actingAs($admin)->get(route('staff.transaksi'))->assertOk()->assertSee('Transaksi Penjualan');
    }

    public function test_detail_transaksi_menampilkan_item_dan_pembayaran(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $customer = User::factory()->create(['role' => 'pelanggan', 'name' => 'Pelanggan Test']);
        $category = Category::create(['name' => 'Kaos']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Kaos Test',
            'price' => 50000,
            'stock' => 10,
        ]);

        $transaction = Transaction::create([
            'customer_id' => null,
            'employee_id' => null,
            'date' => now(),
            'total' => 50000,
            'payment_method' => 'qris',
            'status' => 'completed',
        ]);

        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'subtotal' => 50000,
        ]);

        TransactionPayment::create([
            'transaction_id' => $transaction->id,
            'method_code' => 'qris',
            'reference_code' => 'QRIS-TEST-123',
            'status' => 'paid',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.transaksi.show', $transaction))
            ->assertOk()
            ->assertSee('Kaos Test')
            ->assertSee('QRIS-TEST-123');
    }

    public function test_pelanggan_tidak_bisa_akses_transaksi_tps(): void
    {
        $pelanggan = User::factory()->create(['role' => 'pelanggan']);

        $this->actingAs($pelanggan)->get(route('staff.transaksi'))->assertForbidden();
    }
}
