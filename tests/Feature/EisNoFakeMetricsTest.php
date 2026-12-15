<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\StaffPerformanceSnapshot;
use App\Models\StaffTarget;
use App\Models\Transaction;
use App\Models\User;
use App\Services\EisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EisNoFakeMetricsTest extends TestCase
{
    use RefreshDatabase;

    private function customerIdFor(User $user): int
    {
        return (int) (DB::table('customers')->where('user_id', $user->id)->value('id')
            ?? DB::table('customers')->insertGetId([
                'user_id' => $user->id,
                'name' => $user->name,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
    }

    private function makeStaff(string $name): array
    {
        $user = User::factory()->create(['role' => 'staff', 'name' => $name]);

        return [$user, Employee::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'position' => 'Kasir',
        ])];
    }

    public function test_staff_with_sales_but_no_target_shows_no_achievement_not_zero(): void
    {
        [$staffUser, $employee] = $this->makeStaff('Staf Tanpa Target');
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $period = now()->format('Y-m');

        Transaction::unguarded(fn () => Transaction::create([
            'customer_id' => $this->customerIdFor($customer),
            'employee_id' => $employee->id,
            'date' => now()->subDays(1),
            'total' => 250000,
            'payment_method' => 'Cash',
            'status' => 'completed',
        ]));

        // Pastikan tidak ada target periode berjalan.
        StaffTarget::query()->where('employee_id', $employee->id)->where('period', $period)->delete();

        app(EisService::class)->buildSnapshots($period);

        $snapshot = StaffPerformanceSnapshot::query()->where('employee_id', $employee->id)->where('period', $period)->firstOrFail();
        $this->assertEquals(250000.0, (float) $snapshot->total_sales);
        // Tanpa target: capaian tidak dianggap 100%/0% palsu; exception target tidak dibuat.
        $this->assertDatabaseMissing('eis_exceptions', [
            'employee_id' => $employee->id,
            'period' => $period,
            'type' => 'target_achievement',
        ]);

        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('admin.eis', ['period' => $period]));
        $response->assertOk();
        $response->assertSee('Belum ada target periode ini');
        $response->assertDontSee('0,0%'); // tidak menampilkan capaian 0% palsu untuk staf tanpa target
    }

    public function test_active_staff_is_not_marked_inactive(): void
    {
        [$staffUser, $employee] = $this->makeStaff('Staf Aktif');
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $period = now()->format('Y-m');

        // Aktivitas nyata: transaksi completed baru-baru ini (bukan log saja).
        Transaction::unguarded(fn () => Transaction::create([
            'customer_id' => $this->customerIdFor($customer),
            'employee_id' => $employee->id,
            'date' => now()->subDay(),
            'total' => 100000,
            'payment_method' => 'Cash',
            'status' => 'completed',
            'confirmed_at' => now()->subDay(),
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]));

        app(EisService::class)->buildSnapshots($period);

        $this->assertDatabaseMissing('eis_exceptions', [
            'employee_id' => $employee->id,
            'period' => $period,
            'type' => 'inactive',
        ]);
    }

    public function test_staff_without_data_has_no_fake_approval_or_response(): void
    {
        [$staffUser, $employee] = $this->makeStaff('Staf Kosong');
        $period = now()->format('Y-m');

        app(EisService::class)->syncStaffDimension();
        app(EisService::class)->buildSnapshots($period);

        $snapshot = StaffPerformanceSnapshot::query()->where('employee_id', $employee->id)->where('period', $period)->firstOrFail();
        $this->assertSame(0, (int) $snapshot->restock_submitted);
        $this->assertSame(0, (int) $snapshot->restock_approved);
        // Nilai netral: tidak ada sampel respons/restock -> disimpan 0 di DB tapi UI menampilkan "-".
        $this->assertEquals(0.0, (float) $snapshot->avg_response_hours);

        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('admin.eis', ['period' => $period]));
        $response->assertOk();
        $body = $response->getContent();
        // Baris staf tanpa data tidak boleh menampilkan 100% approval / 0 jam respons palsu.
        $this->assertStringContainsString('Staf Kosong', $body);
        $this->assertStringNotContainsString('100,0%', $body);
    }
}
