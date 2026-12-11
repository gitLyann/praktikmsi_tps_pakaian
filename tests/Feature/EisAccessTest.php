<?php

namespace Tests\Feature;

use App\Models\EisCriterion;
use App\Models\Employee;
use App\Models\StaffPerformanceSnapshot;
use App\Models\Transaction;
use App\Models\User;
use App\Services\EisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EisAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (config('eis.criteria') as $definition) {
            EisCriterion::query()->create([
                'code' => $definition['code'],
                'name' => $definition['name'],
                'type' => $definition['type'],
                'weight' => $definition['weight'],
            ]);
        }
    }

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

    public function test_admin_can_access_eis_pages_and_json(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.eis'))
            ->assertOk()
            ->assertSee('EIS Kinerja Staf')
            ->assertSee('Ranking Kinerja (SAW)')
            ->assertSee('Bobot Kriteria SAW');

        $this->actingAs($admin)->getJson(route('admin.eis.data', ['name' => 'summary']))
            ->assertOk()
            ->assertJsonStructure(['period', 'active_staff', 'avg_target_achievement', 'open_exceptions']);
        $this->actingAs($admin)->getJson(route('admin.eis.data', ['name' => 'ranking']))
            ->assertOk()
            ->assertJsonStructure(['rows']);
        $this->actingAs($admin)->getJson(route('admin.eis.data', ['name' => 'saw-details']))
            ->assertOk()
            ->assertJsonStructure(['criteria', 'rows', 'total_percent']);
    }

    public function test_admin_can_save_saw_weights_and_total_must_be_100(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $criteria = EisCriterion::query()->orderBy('id')->get();
        $this->assertNotEmpty($criteria);

        // Total != 100 ditolak.
        $bad = [];
        foreach ($criteria as $index => $criterion) {
            $bad[] = [
                'criterion_id' => $criterion->id,
                'type' => $criterion->type,
                'weight_percent' => $index === 0 ? 10 : 0,
            ];
        }
        $this->actingAs($admin)->post(route('admin.eis.weights.store'), ['weights' => $bad])
            ->assertSessionHasErrors('weights');

        // Bobot lama tidak berubah.
        $this->assertEqualsWithDelta(
            (float) config('eis.criteria.'.$criteria->first()->code.'.weight'),
            (float) $criteria->first()->fresh()->weight,
            0.0001
        );

        // Total valid 100 diterima.
        $good = [];
        $values = [35, 20, 20, 10, 15];
        foreach ($criteria->values() as $index => $criterion) {
            $good[] = [
                'criterion_id' => $criterion->id,
                'type' => $criterion->type,
                'weight_percent' => $values[$index] ?? 0,
            ];
        }

        $this->actingAs($admin)->post(route('admin.eis.weights.store'), ['weights' => $good])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $sum = (float) EisCriterion::query()->sum('weight');
        $this->assertEqualsWithDelta(1.0, $sum, 0.001);
        $this->assertEqualsWithDelta(0.35, (float) EisCriterion::query()->where('code', 'sales')->value('weight'), 0.001);
        $this->assertEqualsWithDelta(0.15, (float) EisCriterion::query()->where('code', 'avg_response_hours')->value('weight'), 0.001);
    }

    public function test_staff_only_receives_own_performance(): void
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
                'payment_method' => 'EIS Access Test',
                'status' => 'completed',
            ]));
        }

        app(EisService::class)->buildSnapshots($period);

        $this->actingAs($staffA)->get(route('staff.eis.index'))
            ->assertOk()
            ->assertSee('Kinerja Saya')
            ->assertSee('Skor V (SAW)')
            ->assertDontSee('Staf Beta');

        $response = $this->actingAs($staffA)->getJson(route('staff.eis.data', [
            'name' => 'trend',
            'period' => $period,
        ]))->assertOk();

        $this->assertCount(1, $response->json('datasets'));
        $this->assertSame('Staf Alpha', $response->json('datasets.0.name'));
        $this->assertStringNotContainsString('Staf Beta', json_encode($response->json()));

        // Skor/ranking SAW tersimpan dan bisa dibaca untuk staf sendiri.
        $snapshotA = StaffPerformanceSnapshot::query()->where('employee_id', $employeeA->id)->where('period', $period)->first();
        $this->assertNotNull($snapshotA);
        $this->assertNotNull($snapshotA->performance_score);
        $this->assertNotNull($snapshotA->rank);
    }

    public function test_unauthorized_roles_and_guests_are_rejected(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan']);

        $this->actingAs($staff)->get(route('admin.eis'))->assertStatus(403);
        $this->actingAs($pelanggan)->getJson(route('admin.eis.data', ['name' => 'summary']))->assertStatus(403);
        $this->actingAs($pelanggan)->get(route('staff.eis.index'))->assertStatus(403);
        $this->actingAs($admin)->get(route('staff.eis.index'))->assertStatus(403);
        $this->actingAs($staff)->post(route('admin.eis.sync'))->assertStatus(403);
        $this->actingAs($pelanggan)->post(route('admin.eis.sync'))->assertStatus(403);

        auth()->logout();
        $this->get(route('admin.eis'))->assertRedirect(route('login'));
        $this->get(route('staff.eis.index'))->assertRedirect(route('login'));
        $this->getJson(route('admin.eis.data', ['name' => 'summary']))->assertStatus(401);
        $this->getJson(route('staff.eis.data', ['name' => 'trend']))->assertStatus(401);
        $this->post(route('admin.eis.sync'))->assertRedirect(route('login'));
    }
}
