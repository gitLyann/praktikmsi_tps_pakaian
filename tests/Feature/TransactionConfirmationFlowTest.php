<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Employee;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Services\EisService;
use App\Services\TransactionCustomerResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TransactionConfirmationFlowTest extends TestCase
{
    use RefreshDatabase;

    private function makeStaff(string $name = 'Staf A'): array
    {
        $user = User::factory()->create(['role' => 'staff', 'name' => $name]);
        $employee = Employee::query()->create(['user_id' => $user->id, 'name' => $name, 'position' => 'Kasir']);

        return [$user, $employee];
    }

    private function makeProduct(int $stock = 10, int $price = 50000): Product
    {
        $cat = Category::query()->firstOrCreate(['name' => 'Umum']);

        return Product::query()->create([
            'category_id' => $cat->id,
            'name' => 'Produk Tes',
            'type' => 'Kaos',
            'price' => $price,
            'stock' => $stock,
            'size' => 'M',
            'color' => 'Hitam',
        ]);
    }

    private function customerIdFor(User $user): int
    {
        $resolver = app(TransactionCustomerResolver::class);

        return $resolver->customerIdFor($user);
    }

    private function makePendingTransaction(User $customer, Product $product, int $qty = 2): Transaction
    {
        // Simulasikan checkout: stok sudah dikurangi, transaksi pending, employee null.
        $product->decrement('stock', $qty);

        $trx = Transaction::query()->create([
            'customer_id' => $this->customerIdFor($customer),
            'employee_id' => null,
            'date' => now(),
            'total' => $product->price * $qty,
            'payment_method' => 'cod',
            'status' => Transaction::STATUS_PENDING,
        ]);

        $trx->details()->create([
            'product_id' => $product->id,
            'quantity' => $qty,
            'subtotal' => $product->price * $qty,
        ]);

        $trx->payment()->create([
            'method_code' => 'cod',
            'reference_code' => 'REF-1',
            'status' => 'pending',
        ]);

        return $trx->fresh(['details', 'payment']);
    }

    public function test_checkout_creates_pending_transaction_and_reduces_stock(): void
    {
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $product = $this->makeProduct(stock: 10, price: 40000);
        PaymentMethod::query()->create([
            'code' => 'cod', 'name' => 'Bayar di Tempat', 'group_code' => 'tunai', 'is_active' => true, 'sort_order' => 1,
        ]);

        $this->actingAs($customer)->post(route('toko.cart.add', $product->id), ['quantity' => 2]);
        $response = $this->actingAs($customer)->post(route('toko.cart.checkout'), [
            'payment_method' => 'cod',
        ]);

        $response->assertRedirect(route('toko.pesanan'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('transactions', [
            'status' => Transaction::STATUS_PENDING,
            'employee_id' => null,
            'total' => 80000.00,
        ]);
        $this->assertSame(8, $product->fresh()->stock);

        $trx = Transaction::query()->first();
        $this->assertNotNull($trx);
        $this->assertSame(Transaction::STATUS_PENDING, $trx->status);
        $this->assertNull($trx->employee_id);
    }

    public function test_staff_can_confirm_pending_transaction(): void
    {
        [$staffUser, $employee] = $this->makeStaff();
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $product = $this->makeProduct(stock: 10);
        $trx = $this->makePendingTransaction($customer, $product, 2);

        $response = $this->actingAs($staffUser)->post(route('staff.transaksi.confirm', $trx));
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $trx->refresh();
        $this->assertSame(Transaction::STATUS_PROCESSING, $trx->status);
        $this->assertSame($employee->id, $trx->employee_id);
        $this->assertNotNull($trx->confirmed_at);
        $this->assertSame('confirmed', $trx->payment->fresh()->status);
    }

    public function test_customer_cannot_confirm_transaction(): void
    {
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $product = $this->makeProduct();
        $trx = $this->makePendingTransaction($customer, $product, 1);

        $this->actingAs($customer)->post(route('staff.transaksi.confirm', $trx))->assertStatus(403);

        $trx->refresh();
        $this->assertSame(Transaction::STATUS_PENDING, $trx->status);
        $this->assertNull($trx->employee_id);
    }

    public function test_invalid_transition_is_rejected(): void
    {
        [$staffUser] = $this->makeStaff();
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $product = $this->makeProduct();
        $trx = $this->makePendingTransaction($customer, $product, 1);

        // complete tanpa confirm -> ditolak
        $response = $this->actingAs($staffUser)->post(route('staff.transaksi.complete', $trx));
        $response->assertSessionHasErrors('status');
        $this->assertSame(Transaction::STATUS_PENDING, $trx->fresh()->status);

        // confirm lalu confirm lagi -> ditolak
        $this->actingAs($staffUser)->post(route('staff.transaksi.confirm', $trx))->assertSessionHasNoErrors();
        $response2 = $this->actingAs($staffUser)->post(route('staff.transaksi.confirm', $trx));
        $response2->assertSessionHasErrors('status');
        $this->assertSame(Transaction::STATUS_PROCESSING, $trx->fresh()->status);
    }

    public function test_cancel_requires_reason_and_restores_stock(): void
    {
        [$staffUser] = $this->makeStaff();
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $product = $this->makeProduct(stock: 10);
        $trx = $this->makePendingTransaction($customer, $product, 3);
        $this->assertSame(7, $product->fresh()->stock);

        // tanpa alasan -> ditolak
        $response = $this->actingAs($staffUser)->post(route('staff.transaksi.cancel', $trx), [
            'cancel_reason' => '',
        ]);
        $response->assertSessionHasErrors('cancel_reason');
        $this->assertSame(Transaction::STATUS_PENDING, $trx->fresh()->status);
        $this->assertSame(7, $product->fresh()->stock);

        // dengan alasan -> batal & stok kembali
        $response2 = $this->actingAs($staffUser)->post(route('staff.transaksi.cancel', $trx), [
            'cancel_reason' => 'Stok rusak',
        ]);
        $response2->assertSessionHasNoErrors();
        $trx->refresh();
        $this->assertSame(Transaction::STATUS_CANCELLED, $trx->status);
        $this->assertSame('Stok rusak', $trx->cancel_reason);
        $this->assertNotNull($trx->cancelled_at);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame('cancelled', $trx->payment->fresh()->status);
    }

    public function test_completed_transaction_counts_in_eis_metrics_and_pending_cancelled_do_not(): void
    {
        [$staffUser, $employee] = $this->makeStaff('Staf EIS');
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $product = $this->makeProduct(stock: 50, price: 100000);
        $period = now()->format('Y-m');

        // completed via flow
        $trxCompleted = $this->makePendingTransaction($customer, $product, 2); // 200k
        $this->actingAs($staffUser)->post(route('staff.transaksi.confirm', $trxCompleted));
        $this->actingAs($staffUser)->post(route('staff.transaksi.complete', $trxCompleted));

        // pending (tidak dihitung)
        $this->makePendingTransaction($customer, $product, 1);

        // cancelled (tidak dihitung)
        $trxCancelled = $this->makePendingTransaction($customer, $product, 1);
        $this->actingAs($staffUser)->post(route('staff.transaksi.cancel', $trxCancelled), ['cancel_reason' => 'Batal']);

        $eis = app(EisService::class);
        $eis->syncStaffDimension();
        $snapshots = $eis->buildSnapshots($period);

        $snapshot = $snapshots->firstWhere('employee_id', $employee->id);
        $this->assertNotNull($snapshot);
        $this->assertSame(1, (int) $snapshot->transactions_count);
        $this->assertEqualsWithDelta(200000.0, (float) $snapshot->total_sales, 0.01);
    }

    public function test_fact_staff_daily_matches_eis_metrics_and_is_idempotent(): void
    {
        [$staffUser, $employee] = $this->makeStaff('Staf ETL');
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $product = $this->makeProduct(stock: 50, price: 75000);
        $period = now()->format('Y-m');

        $trx = $this->makePendingTransaction($customer, $product, 2); // 150k
        $this->actingAs($staffUser)->post(route('staff.transaksi.confirm', $trx));
        $this->actingAs($staffUser)->post(route('staff.transaksi.complete', $trx));

        $eis = app(EisService::class);
        $eis->sync(true);
        $snapshot = $eis->buildSnapshots($period)->firstWhere('employee_id', $employee->id);

        $fact = DB::connection('eis')->table('fact_staff_daily')
            ->where('staff_id', $employee->id)
            ->whereDate('tanggal', now()->toDateString())
            ->first();

        $this->assertNotNull($fact);
        $this->assertEquals((int) $snapshot->transactions_count, (int) $fact->transaksi_dilayani);
        $this->assertEqualsWithDelta((float) $snapshot->total_sales, (float) $fact->omzet_dilayani, 0.01);

        // Idempoten
        $eis->sync();
        $count = DB::connection('eis')->table('fact_staff_daily')
            ->where('staff_id', $employee->id)
            ->whereDate('tanggal', now()->toDateString())
            ->count();
        $this->assertSame(1, $count);
    }
}
