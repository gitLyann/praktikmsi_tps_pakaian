<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DssRun;
use App\Models\EsExternalFactor;
use App\Models\EsKpiTarget;
use App\Models\Product;
use App\Models\RestockRequest;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EsExecutiveSupportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'name' => 'Manager Uji']);
    }

    private function customer(string $name = 'Pelanggan Uji'): User
    {
        return User::factory()->create(['role' => 'pelanggan', 'name' => $name]);
    }

    private function product(string $name = 'Kaos Uji', int $stock = 10): Product
    {
        $category = Category::query()->firstOrCreate(['name' => 'Atasan']);

        return Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'price' => 100000,
            'stock' => $stock,
        ]);
    }

    private function customerIdFor(User $user): int
    {
        $row = DB::selectOne("SELECT name FROM sqlite_master WHERE type='table' AND name='customers'");
        if ($row) {
            return (int) (DB::table('customers')->where('user_id', $user->id)->value('id')
                ?? DB::table('customers')->insertGetId(['user_id' => $user->id, 'name' => $user->name, 'created_at' => now(), 'updated_at' => now()]));
        }

        return (int) $user->id;
    }

    private function transaction(User $customer, Product $product, float $total, Carbon $date, string $status = Transaction::STATUS_COMPLETED, ?Carbon $createdAt = null): Transaction
    {
        $createdAt = $createdAt ?? $date->copy();
        $transaction = Transaction::unguarded(fn () => Transaction::create([
            'customer_id' => $this->customerIdFor($customer),
            'employee_id' => null,
            'date' => $date,
            'total' => $total,
            'payment_method' => 'Cash',
            'status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]));

        TransactionDetail::unguarded(fn () => TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'subtotal' => $total,
            'created_at' => $date,
            'updated_at' => $date,
        ]));

        return $transaction;
    }

    public function test_kpi_only_counts_completed_and_uses_targets_for_achievement(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $product = $this->product();

        $this->transaction($customer, $product, 100000, Carbon::parse('2026-12-10 10:00:00'));
        $this->transaction($customer, $product, 200000, Carbon::parse('2026-12-11 10:00:00'));
        $this->transaction($customer, $product, 999000, Carbon::parse('2026-12-11 12:00:00'), Transaction::STATUS_PENDING);
        $this->transaction($customer, $product, 50000, Carbon::parse('2026-12-12 12:00:00'), Transaction::STATUS_CANCELLED);
        // Periode sebelumnya (30 hari sebelum 16 Nov 2026).
        $this->transaction($customer, $product, 100000, Carbon::parse('2026-11-01 10:00:00'));

        EsKpiTarget::query()->create([
            'period' => '2026-12',
            'revenue_target' => 600000,
            'transaction_target' => 4,
            'avg_order_value_target' => 200000,
            'max_cancellation_rate' => 10,
            'created_by' => $admin->id,
        ]);

        $summary = $this->actingAs($admin)
            ->getJson(route('admin.es.data.summary', ['preset' => '30']))
            ->assertOk()
            ->json();

        $this->assertEquals(300000.0, $summary['revenue']['value']);
        $this->assertEquals(2, $summary['transactions']['value']);
        $this->assertEquals(150000.0, $summary['avg_order_value']['value']);
        $this->assertEquals(25.0, $summary['cancellation_rate']['value']);
        $this->assertEquals(1, $summary['cancellation_rate']['cancelled']);
        $this->assertEquals(4, $summary['cancellation_rate']['total']);

        $this->assertEquals(50.0, $summary['revenue']['achievement_percent']);
        $this->assertSame('Kritis', $summary['revenue']['status_label']);
        $this->assertEquals(50.0, $summary['transactions']['achievement_percent']);
        $this->assertEquals(75.0, $summary['avg_order_value']['achievement_percent']);
        $this->assertEquals(40.0, $summary['cancellation_rate']['achievement_percent']);
        $this->assertSame('up', $summary['revenue']['direction']);
        $this->assertEquals(200.0, $summary['revenue']['change_percent']);

        $this->assertEquals(600000.0, $summary['revenue']['target']);
        $this->assertEquals(4, $summary['transactions']['target']);
    }

    public function test_alert_executive_has_thresholds_and_drilldown_links(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $product = $this->product('Produk Kritis', 1);

        $this->transaction($customer, $product, 100000, Carbon::parse('2026-12-10 10:00:00'));
        $this->transaction($customer, $product, 50000, Carbon::parse('2026-12-11 10:00:00'), Transaction::STATUS_CANCELLED);
        $this->transaction($customer, $product, 50000, Carbon::parse('2026-12-12 10:00:00'), Transaction::STATUS_CANCELLED);
        $this->transaction($customer, $product, 50000, Carbon::parse('2026-12-13 10:00:00'), Transaction::STATUS_CANCELLED);
        $this->transaction($customer, $product, 75000, Carbon::parse('2026-12-12 09:00:00'), Transaction::STATUS_PENDING, now()->subDays(3));

        $employeeId = DB::table('employees')->insertGetId([
            'user_id' => $admin->id,
            'name' => $admin->name,
            'position' => 'Manager',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        RestockRequest::unguarded(fn () => RestockRequest::create([
            'product_id' => $product->id,
            'employee_id' => $employeeId,
            'jumlah_restock' => 10,
            'status' => 'pending',
            'catatan' => 'uji',
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]));

        DssRun::query()->create([
            'name' => 'SAW Uji',
            'type' => 'saw',
            'status' => 'completed',
            'payload' => ['saw' => ['scores' => [
                ['supplier_name' => 'Pemasok Baik', 'score' => 0.90, 'rank' => 1],
                ['supplier_name' => 'Pemasok Lemah', 'score' => 0.20, 'rank' => 2],
            ]]],
        ]);

        $alerts = $this->actingAs($admin)
            ->getJson(route('admin.es.data.alerts', ['preset' => '30']))
            ->assertOk()
            ->json();

        $titles = array_column($alerts['items'], 'title');
        $this->assertContains('Stok kritis', $titles);
        $this->assertContains('Pesanan menunggu lama', $titles);
        $this->assertContains('Lonjakan pembatalan', $titles);
        $this->assertContains('Skor pemasok rendah', $titles);

        foreach ($alerts['items'] as $alert) {
            $this->assertArrayHasKey('link', $alert);
            $this->assertNotEmpty($alert['link']);
        }
    }

    public function test_external_factor_crud_active_list_and_access_control(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.es.factors.store'), [
            'name' => 'Ramadan 2026',
            'category' => 'musim',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'impact' => 'positive',
            'description' => 'Permintaan meningkat.',
        ])->assertRedirect(route('admin.es').'#faktor-eksternal');

        $factor = EsExternalFactor::query()->firstOrFail();
        $this->assertSame('Ramadan 2026', $factor->name);

        $summary = $this->actingAs($admin)
            ->getJson(route('admin.es.data.summary', ['preset' => '30']))
            ->assertOk()
            ->json();
        $active = collect($summary['active_factors']);
        $this->assertTrue($active->contains(fn (array $row) => $row['name'] === 'Ramadan 2026' && $row['impact_label'] === 'Positif'));

        $this->actingAs($admin)->put(route('admin.es.factors.update', $factor), [
            'name' => 'Ramadan 2026 (revisi)',
            'category' => 'promo',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-20',
            'impact' => 'negative',
            'description' => 'Revisi.',
        ])->assertRedirect(route('admin.es').'#faktor-eksternal');

        $factor->refresh();
        $this->assertSame('Ramadan 2026 (revisi)', $factor->name);
        $this->assertSame('negative', $factor->impact);

        // Halaman ringkas: kartu KPI, tren transaksi, panel faktor, dan tautan drill-down.
        $this->actingAs($admin)->get(route('admin.es'))
            ->assertOk()
            ->assertSee('Faktor Eksternal')
            ->assertSee('Ramadan 2026 (revisi)')
            ->assertSee('Tren Jumlah Transaksi')
            ->assertSee('data-kpi="revenue"', false)
            ->assertSee('admin/es/drilldown/revenue', false)
            ->assertSee('admin/es/factors', false);

        $this->actingAs($admin)->post(route('admin.es.factors.store'), [
            'name' => 'Salah Rentang',
            'category' => 'libur',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-01',
            'impact' => 'neutral',
        ])->assertSessionHasErrors('end_date');

        $this->actingAs($admin)->delete(route('admin.es.factors.destroy', $factor))->assertRedirect(route('admin.es').'#faktor-eksternal');
        $this->assertDatabaseMissing('es_external_factors', ['id' => $factor->id]);

        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff)->post(route('admin.es.factors.store'), [])->assertStatus(403);
        $this->actingAs($staff)->get(route('admin.es.drilldown', ['type' => 'revenue']))->assertStatus(403);
        auth()->logout();
        $this->getJson(route('admin.es.data.factors'))->assertStatus(401);
    }

    public function test_drilldown_renders_details_and_supplier_uses_latest_saw_scores(): void
    {
        $admin = $this->admin();
        $customer = $this->customer('Siti Pelanggan');
        $product = $this->product('Blouse Batik', 3);
        $transaction = $this->transaction($customer, $product, 120000, Carbon::parse('2026-12-10 10:00:00'));

        DssRun::query()->create([
            'name' => 'SAW Terbaru',
            'type' => 'saw',
            'status' => 'completed',
            'payload' => ['saw' => ['scores' => [
                ['supplier_name' => 'Pemasok Utama', 'score' => 0.91, 'rank' => 1],
                ['supplier_name' => 'Pemasok Cadangan', 'score' => 0.33, 'rank' => 2],
            ]]],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.es.drilldown', ['type' => 'revenue', 'from' => '2026-11-16', 'to' => '2026-12-15']))
            ->assertOk()
            ->assertSee('Rincian Omzet')
            ->assertSee('Atasan')
            ->assertSee('#'.$transaction->id)
            ->assertSee('Siti Pelanggan')
            ->assertSee('Rp 120.000');

        $this->actingAs($admin)
            ->get(route('admin.es.drilldown', ['type' => 'supplier', 'from' => '2026-11-16', 'to' => '2026-12-15']))
            ->assertOk()
            ->assertSee('Pemasok Utama')
            ->assertSee('0,9100')
            ->assertSee('Rendah');

        $ranking = $this->actingAs($admin)
            ->getJson(route('admin.es.data.chart', ['name' => 'supplier-ranking', 'preset' => '30']))
            ->assertOk()
            ->json();
        $this->assertSame(['Pemasok Utama', 'Pemasok Cadangan'], $ranking['labels']);
        $this->assertEquals([0.91, 0.33], $ranking['datasets'][0]['data']);

        $trend = $this->actingAs($admin)
            ->getJson(route('admin.es.data.chart', ['name' => 'transaction-trend', 'preset' => '30']))
            ->assertOk()
            ->json();
        $this->assertSame('Harian', $trend['meta']['granularity']);
        $this->assertCount(30, $trend['labels']);
    }
}
