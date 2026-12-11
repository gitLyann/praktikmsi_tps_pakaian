<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DimStaff;
use App\Models\DssRun;
use App\Models\DssSupplierScore;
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
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EisSyncRealDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_eis_sync_handles_realistic_data_and_multiple_date_groups(): void
    {
        Carbon::setTestNow('2026-12-10 08:00:00');

        [$staffAUser, $staffA] = $this->makeStaff('Staf A');
        [$staffBUser, $staffB] = $this->makeStaff('Staf B');
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $category = Category::query()->create(['name' => 'Kaos']);
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Kaos Polos',
            'price' => 50000,
            'stock' => 10,
        ]);
        $supplier = Supplier::query()->create(['code' => 'SUP-001', 'name' => 'Supplier A', 'is_active' => true]);

        // Data seperti nyata: transaksi selesai di beberapa tanggal berbeda (memicu >1 group DATE).
        $this->createCompletedTransaction($customer, $staffA, '2026-12-01 09:00:00', 120000);
        $this->createCompletedTransaction($customer, $staffA, '2026-12-02 10:00:00', 80000);
        $this->createCompletedTransaction($customer, $staffB, '2026-12-02 11:00:00', 50000);

        // Kasus data kotor nyata disimulasikan oleh >1 baris group tanggal (restock/tx)
        // yang sebelumnya menghasilkan key numerik "1" ikut ter-parse sebagai tanggal.
        // (Reproduksi bug utama: merge(keys()) -> Carbon::parse('1')).

        // Pengajuan restock di beberapa tanggal.
        RestockRequest::unguarded(fn () => RestockRequest::create([
            'product_id' => $product->id,
            'employee_id' => $staffA->id,
            'jumlah_restock' => 5,
            'status' => 'approved',
            'catatan' => 'restock A1',
            'created_at' => '2026-12-01 08:00:00',
            'updated_at' => '2026-12-01 12:00:00',
        ]));
        RestockRequest::unguarded(fn () => RestockRequest::create([
            'product_id' => $product->id,
            'employee_id' => $staffA->id,
            'jumlah_restock' => 3,
            'status' => 'pending',
            'catatan' => 'restock A2',
            'created_at' => '2026-12-03 08:00:00',
            'updated_at' => '2026-12-03 08:00:00',
        ]));

        // Penilaian pemasok (aktivitas supplier_evaluated).
        $runPayload = [
            'type' => 'saw',
            'created_by' => $staffAUser->id,
            'notes' => 'run lama',
        ];
        if (Schema::hasColumn('dss_runs', 'name')) {
            $runPayload['name'] = 'Run SAW Test';
        }
        if (Schema::hasColumn('dss_runs', 'period')) {
            $runPayload['period'] = '2026-12';
        }
        if (Schema::hasColumn('dss_runs', 'meta')) {
            $runPayload['meta'] = [];
        }
        $run = DssRun::query()->create($runPayload);
        $scorePayload = [
            'dss_run_id' => $run->id,
            'supplier_id' => $supplier->id,
        ];
        if (Schema::hasColumn('dss_supplier_scores', 'rank')) {
            $scorePayload['rank'] = 1;
        }
        if (Schema::hasColumn('dss_supplier_scores', 'is_best')) {
            $scorePayload['is_best'] = true;
        }
        if (Schema::hasColumn('dss_supplier_scores', 'final_score')) {
            $scorePayload['final_score'] = 0.8;
        }
        if (Schema::hasColumn('dss_supplier_scores', 'score')) {
            $scorePayload['score'] = 0.8;
        }
        // Kolom dss_criterion_id bisa ada/required tergantung skema; buat criterion bila perlu.
        if (Schema::hasColumn('dss_supplier_scores', 'dss_criterion_id')) {
            $criterionId = DB::table('dss_criteria')->value('id');
            if (! $criterionId && Schema::hasTable('dss_criteria')) {
                $payload = [
                    'name' => 'Harga',
                    'type' => 'benefit',
                    'weight' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if (Schema::hasColumn('dss_criteria', 'code')) {
                    $payload['code'] = 'C1';
                }
                $criterionId = DB::table('dss_criteria')->insertGetId($payload);
            }
            if ($criterionId) {
                $scorePayload['dss_criterion_id'] = $criterionId;
            }
        }
        DssSupplierScore::unguarded(fn () => DssSupplierScore::query()->create($scorePayload));

        // Snapshot lama EIS (simulasi data EIS existing).
        StaffPerformanceSnapshot::query()->create([
            'employee_id' => $staffA->id,
            'period' => '2026-11',
            'transactions_count' => 9,
            'total_sales' => 999000,
            'avg_order_value' => 111000,
            'restock_submitted' => 1,
            'restock_approved' => 1,
            'evaluations_count' => 1,
            'avg_response_hours' => 2,
            'target_achievement' => 90,
            'performance_score' => 0.5,
            'rank' => 1,
            'status' => 'green',
        ]);

        $this->artisan('eis:sync', ['--fresh' => true])
            ->assertExitCode(0);

        $this->assertSame(2, DimStaff::query()->count());
        $this->assertGreaterThanOrEqual(3, FactStaffDaily::query()->count());

        $aDay1 = FactStaffDaily::query()->where('staff_id', $staffA->id)->whereDate('tanggal', '2026-12-01')->first();
        $this->assertNotNull($aDay1);
        $this->assertSame(1, $aDay1->transaksi_dilayani);
        $this->assertSame(1, $aDay1->restock_diajukan);
        $this->assertSame(1, $aDay1->restock_disetujui);
        $this->assertEquals(120000.0, (float) $aDay1->omzet_dilayani);

        $aDay2 = FactStaffDaily::query()->where('staff_id', $staffA->id)->whereDate('tanggal', '2026-12-02')->first();
        $this->assertNotNull($aDay2);
        $this->assertSame(1, $aDay2->transaksi_dilayani);
        $this->assertEquals(80000.0, (float) $aDay2->omzet_dilayani);

        $aDay3 = FactStaffDaily::query()->where('staff_id', $staffA->id)->whereDate('tanggal', '2026-12-03')->first();
        $this->assertNotNull($aDay3);
        $this->assertSame(0, $aDay3->transaksi_dilayani);
        $this->assertSame(1, $aDay3->restock_diajukan);
        $this->assertSame(0, $aDay3->restock_disetujui);

        $this->assertDatabaseHas('etl_runs', [
            'status' => 'success',
        ], 'eis');

        $runRow = EtlRun::query()->latest('id')->first();
        $this->assertNotNull($runRow);
        $this->assertSame('success', $runRow->status);
        $this->assertGreaterThan(0, (int) $runRow->jumlah_baris);
        $this->assertNull($runRow->error);

        // Idempotent: jalankan lagi, tidak dobel dan tidak error.
        $this->artisan('eis:sync')->assertExitCode(0);
        $this->assertSame(2, DimStaff::query()->count());
        $this->assertSame(
            FactStaffDaily::query()->count(),
            FactStaffDaily::query()->get()->unique(fn ($r) => $r->tanggal->format('Y-m-d').'|'.$r->staff_id)->count()
        );

        // Snapshot lama tetap boleh ada (bukan tabel yang di-fresh).
        $this->assertSame(1, StaffPerformanceSnapshot::query()->where('period', '2026-11')->count());

        Carbon::setTestNow();
    }

    public function test_fresh_only_rebuilds_dim_fact_and_etl_runs(): void
    {
        Carbon::setTestNow('2026-12-10 08:00:00');

        [$staffUser, $staff] = $this->makeStaff('Staf Fresh');
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $this->createCompletedTransaction($customer, $staff, '2026-12-05 09:00:00', 100000);

        // Isi data EIS yang TIDAK boleh tersentuh oleh --fresh.
        EisCriterion::query()->create([
            'code' => 'C1',
            'name' => 'Omzet',
            'type' => 'benefit',
            'weight' => 1,
        ]);
        StaffTarget::query()->create([
            'employee_id' => $staff->id,
            'period' => '2026-12',
            'sales_target' => 1000000,
            'transaction_target' => 10,
        ]);
        StaffActivityLog::query()->create([
            'employee_id' => $staff->id,
            'activity_type' => 'transaction_processed',
            'reference_type' => 'transaction',
            'reference_id' => 999,
            'occurred_at' => now(),
            'meta' => ['total' => 1000],
        ]);
        StaffPerformanceSnapshot::query()->create([
            'employee_id' => $staff->id,
            'period' => '2026-11',
            'transactions_count' => 1,
            'total_sales' => 1000,
            'avg_order_value' => 1000,
            'restock_submitted' => 0,
            'restock_approved' => 0,
            'evaluations_count' => 0,
            'avg_response_hours' => 0,
            'target_achievement' => 10,
            'performance_score' => 0.1,
            'rank' => 1,
            'status' => 'red',
        ]);
        EisException::query()->create([
            'employee_id' => $staff->id,
            'period' => '2026-12',
            'type' => 'target_below',
            'severity' => 'warning',
            'message' => 'Target rendah',
        ]);

        $this->artisan('eis:sync')->assertExitCode(0);
        $this->assertSame(1, DimStaff::query()->where('id', $staff->id)->count());
        $this->assertSame(1, FactStaffDaily::query()->where('staff_id', $staff->id)->count());
        $this->assertSame(1, EtlRun::query()->where('status', 'success')->count());

        $activityCountBeforeFresh = StaffActivityLog::query()->count();

        $snapshotId = StaffPerformanceSnapshot::query()->where('period', '2026-11')->value('id');
        $dimCountBefore = DimStaff::query()->count();
        $factCountBefore = FactStaffDaily::query()->count();

        // --fresh: hanya dim_staff, fact_staff_daily, etl_runs yang dibangun ulang.
        $this->artisan('eis:sync', ['--fresh' => true])->assertExitCode(0);

        $this->assertSame($dimCountBefore, DimStaff::query()->count());
        $this->assertSame($factCountBefore, FactStaffDaily::query()->count());
        $this->assertSame(1, DimStaff::query()->where('id', $staff->id)->count());
        $this->assertSame(1, FactStaffDaily::query()->where('staff_id', $staff->id)->count());

        // --fresh membangun ulang etl_runs (riwayat lama dibersihkan) dan mencatat run sukses baru.
        $this->assertDatabaseHas('etl_runs', ['status' => 'success'], 'eis');
        $this->assertSame(0, EtlRun::query()->where('status', 'failed')->count());
        $this->assertSame(1, EtlRun::query()->where('status', 'success')->count());

        // Tabel lain TIDAK boleh tersentuh oleh --fresh.
        $this->assertSame(1, EisCriterion::query()->count());
        $this->assertSame(1, StaffTarget::query()->count());
        // staff_activity_logs tidak boleh dihapus/di-reset oleh --fresh.
        $this->assertSame($activityCountBeforeFresh, StaffActivityLog::query()->count());
        $this->assertDatabaseHas('staff_activity_logs', [
            'employee_id' => $staff->id,
            'activity_type' => 'transaction_processed',
            'reference_type' => 'transaction',
            'reference_id' => 999,
        ], 'eis');
        $this->assertSame($snapshotId, StaffPerformanceSnapshot::query()->where('period', '2026-11')->value('id'));

        // Exception manual lama harus tetap ada dan tidak diubah oleh --fresh.
        $original = EisException::query()
            ->where('employee_id', $staff->id)
            ->where('type', 'target_below')
            ->first();
        $this->assertNotNull($original);
        $this->assertSame('warning', $original->severity);
        $this->assertSame('Target rendah', $original->message);

        Carbon::setTestNow();
    }

    public function test_sync_failure_is_recorded_in_etl_runs(): void
    {
        [$staffUser, $staff] = $this->makeStaff('Staf Fail');
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $this->createCompletedTransaction($customer, $staff, '2026-12-05 09:00:00', 100000);

        // Paksa kegagalan dengan menghapus tabel fact_staff_daily di koneksi eis.
        Schema::connection('eis')->drop('fact_staff_daily');

        try {
            Artisan::call('eis:sync');
        } catch (\Throwable $e) {
            // expected: sync gagal karena tabel fact hilang
        }

        $run = EtlRun::query()->latest('id')->first();
        $this->assertNotNull($run);
        $this->assertSame('failed', $run->status);
        $this->assertNotNull($run->selesai);
        $this->assertNotEmpty($run->error);
        $this->assertSame(0, EtlRun::query()->where('status', 'success')->count());
    }

    private function createCompletedTransaction(User $customer, Employee $employee, string $date, float $total): void
    {
        Transaction::unguarded(fn () => Transaction::create([
            'customer_id' => $this->customerIdFor($customer),
            'employee_id' => $employee->id,
            'date' => $date,
            'total' => $total,
            'payment_method' => 'Cash',
            'status' => 'completed',
        ]));
    }

    /**
     * @return array{0: User, 1: Employee}
     */
    private function makeStaff(string $name): array
    {
        $user = User::factory()->create(['role' => 'staff', 'name' => $name]);

        return [$user, Employee::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'position' => 'Kasir',
        ])];
    }

    private function customerIdFor(User $user): int
    {
        $row = DB::selectOne("SELECT name FROM sqlite_master WHERE type='table' AND name='customers'");

        if ($row) {
            $existing = DB::table('customers')->where('user_id', $user->id)->value('id');
            if ($existing) {
                return (int) $existing;
            }

            return (int) DB::table('customers')->insertGetId([
                'user_id' => $user->id,
                'name' => $user->name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return (int) $user->id;
    }
}
