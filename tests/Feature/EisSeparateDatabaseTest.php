<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DimStaff;
use App\Models\EisCriterion;
use App\Models\EisException;
use App\Models\Employee;
use App\Models\EtlRun;
use App\Models\FactStaffDaily;
use App\Models\Product;
use App\Models\RestockRequest;
use App\Models\StaffActivityLog;
use App\Models\StaffPerformanceSnapshot;
use App\Models\StaffTarget;
use App\Models\Transaction;
use App\Models\User;
use App\Services\EisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EisSeparateDatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_eis_models_use_eis_connection(): void
    {
        $models = [
            new EisCriterion,
            new StaffTarget,
            new StaffActivityLog,
            new StaffPerformanceSnapshot,
            new EisException,
            new DimStaff,
            new FactStaffDaily,
            new EtlRun,
        ];

        foreach ($models as $model) {
            $this->assertSame('eis', $model->getConnectionName(), $model::class.' harus memakai koneksi eis');
        }
    }

    public function test_eis_model_queries_hit_eis_connection_not_main(): void
    {
        DimStaff::query()->create([
            'id' => 9001,
            'user_id' => 9001,
            'name' => 'Staf EIS',
            'jabatan' => 'Kasir',
        ]);

        $this->assertSame(1, DB::connection('eis')->table('dim_staff')->where('id', 9001)->count());
        $this->assertFalse(Schema::connection(config('database.default'))->hasTable('dim_staff'));
    }

    public function test_eis_sync_is_idempotent_and_fresh_clears_fact_and_dim(): void
    {
        [$staffUser, $employee] = $this->makeStaff('Staf Sync');
        $category = Category::query()->create(['name' => 'Sync']);
        $product = Product::query()->create(['category_id' => $category->id, 'name' => 'Kaos', 'price' => 100000, 'stock' => 10]);
        $customer = User::factory()->create(['role' => 'pelanggan']);

        Transaction::unguarded(fn () => Transaction::create([
            'customer_id' => $this->customerIdFor($customer),
            'employee_id' => $employee->id,
            'date' => now()->subDay(),
            'total' => 150000,
            'payment_method' => 'Cash',
            'status' => 'completed',
        ]));
        RestockRequest::unguarded(fn () => RestockRequest::create([
            'product_id' => $product->id,
            'employee_id' => $employee->id,
            'jumlah_restock' => 5,
            'status' => 'approved',
            'catatan' => 'sync',
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]));

        $this->artisan('eis:sync')->assertExitCode(0);

        $this->assertSame(1, DimStaff::query()->count());
        $this->assertSame(1, FactStaffDaily::query()->count());
        $fact = FactStaffDaily::query()->firstOrFail();
        $this->assertSame(1, $fact->transaksi_dilayani);
        $this->assertSame(1, $fact->restock_diajukan);
        $this->assertSame(1, $fact->restock_disetujui);
        $this->assertEquals(150000.0, (float) $fact->omzet_dilayani);
        $this->assertSame(1, EtlRun::query()->where('status', 'success')->count());

        // Idempotent: sync lagi tidak menggandakan baris dim/fact.
        $this->artisan('eis:sync')->assertExitCode(0);
        $this->assertSame(1, DimStaff::query()->count());
        $this->assertSame(1, FactStaffDaily::query()->count());
        $this->assertSame(2, EtlRun::query()->where('status', 'success')->count());

        // --fresh: membersihkan dim/fact lalu isi ulang (tanpa duplikat).
        $this->artisan('eis:sync', ['--fresh' => true])->assertExitCode(0);
        $this->assertSame(1, DimStaff::query()->count());
        $this->assertSame(1, FactStaffDaily::query()->count());
    }

    public function test_eis_migrate_legacy_copies_rows_to_eis_db_and_is_idempotent(): void
    {
        // Simulasikan data EIS lama di database utama (tabel lama masih ada di DB utama).
        $main = DB::connection(config('database.default'));

        $main->table('eis_criteria')->insert([
            'id' => 1,
            'code' => 'C1',
            'name' => 'Omzet',
            'type' => 'benefit',
            'weight' => 0.4,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create(['role' => 'staff']);
        $employee = Employee::query()->create(['user_id' => $user->id, 'name' => $user->name, 'position' => 'Kasir']);

        $main->table('staff_targets')->insert([
            'id' => 10,
            'employee_id' => $employee->id,
            'period' => now()->format('Y-m'),
            'sales_target' => 1000000,
            'transaction_target' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('eis:migrate-legacy')->assertExitCode(0);

        $this->assertSame(
            $main->table('eis_criteria')->count(),
            DB::connection('eis')->table('eis_criteria')->count()
        );
        $this->assertSame(
            $main->table('staff_targets')->count(),
            DB::connection('eis')->table('staff_targets')->count()
        );
        $this->assertSame(1, (int) DB::connection('eis')->table('eis_criteria')->where('id', 1)->value('id'));
        $this->assertSame(10, (int) DB::connection('eis')->table('staff_targets')->where('id', 10)->value('id'));

        // Idempotent: jalankan lagi, jumlah baris tetap sama.
        $this->artisan('eis:migrate-legacy')->assertExitCode(0);
        $this->assertSame(1, DB::connection('eis')->table('eis_criteria')->count());
        $this->assertSame(1, DB::connection('eis')->table('staff_targets')->count());
    }

    public function test_eis_migrate_legacy_dry_run_does_not_copy(): void
    {
        $main = DB::connection(config('database.default'));
        $main->table('eis_criteria')->insert([
            'id' => 2,
            'code' => 'C2',
            'name' => 'Transaksi',
            'type' => 'benefit',
            'weight' => 0.2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('eis:migrate-legacy', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, DB::connection('eis')->table('eis_criteria')->count());
        $this->assertSame(1, $main->table('eis_criteria')->count());
    }

    public function test_admin_can_trigger_sync_and_staff_cannot(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($admin)->post(route('admin.eis.sync'))->assertRedirect();
        $this->assertDatabaseHas('etl_runs', ['status' => 'success'], 'eis');

        $this->actingAs($staff)->post(route('admin.eis.sync'))->assertStatus(403);
    }

    public function test_staff_only_sees_own_performance_after_sync(): void
    {
        [$staffA, $employeeA] = $this->makeStaff('Staf Alpha');
        [$staffB, $employeeB] = $this->makeStaff('Staf Beta');
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $period = now()->format('Y-m');

        foreach ([[$employeeA, 250000], [$employeeB, 900000]] as [$employee, $total]) {
            Transaction::unguarded(fn () => Transaction::create([
                'customer_id' => $this->customerIdFor($customer),
                'employee_id' => $employee->id,
                'date' => now()->subDays(1),
                'total' => $total,
                'payment_method' => 'Cash',
                'status' => 'completed',
            ]));
        }

        $this->artisan('eis:sync')->assertExitCode(0);
        app(EisService::class)->buildSnapshots($period);

        $this->actingAs($staffA)->get(route('staff.eis.index'))
            ->assertOk()
            ->assertSee('Kinerja Saya')
            ->assertDontSee('Staf Beta');
    }

    private function customerIdFor(User $user): int
    {
        $row = DB::selectOne("SELECT name FROM sqlite_master WHERE type='table' AND name='customers'");
        if ($row) {
            return (int) (DB::table('customers')->where('user_id', $user->id)->value('id')
                ?? DB::table('customers')->insertGetId([
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
        }

        return (int) $user->id;
    }

    /**
     * @return array{0: User, 1: Employee}
     */
    private function makeStaff(string $name): array
    {
        $user = User::factory()->create(['role' => 'staff', 'name' => $name]);
        $employee = Employee::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'position' => 'Kasir',
        ]);

        return [$user, $employee];
    }
}
