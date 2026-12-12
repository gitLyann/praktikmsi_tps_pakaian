<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Services\EisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Tahap47UiFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_transaksi_page_has_no_browser_confirm(): void
    {
        $staff = $this->buatUserStaf();

        $response = $this->actingAs($staff)->get(route('staff.transaksi'));

        $response->assertOk();
        $response->assertDontSee('confirm(', false);
        $response->assertDontSee('onsubmit="confirm', false);
        $response->assertSee('data-tx-confirm-form', false);
        $response->assertSee('id="txConfirmModal"', false);
        $response->assertSee('class="lm-confirm-modal"', false);
        $response->assertSee('lm-confirm-backdrop', false);
        $response->assertSee('hidden', false);
    }

    public function test_staff_transaksi_detail_page_has_no_browser_confirm(): void
    {
        $staff = $this->buatUserStaf();
        $transaction = $this->buatTransaksiPending();

        $response = $this->actingAs($staff)->get(route('staff.transaksi.show', $transaction));

        $response->assertOk();
        $response->assertDontSee('confirm(', false);
        $response->assertDontSee('onsubmit="confirm', false);
        $response->assertSee('txConfirmModal', false);
    }

    public function test_cancel_without_reason_is_rejected(): void
    {
        $staff = $this->buatUserStaf();
        $transaction = $this->buatTransaksiPending();

        $response = $this->actingAs($staff)->post(route('staff.transaksi.cancel', $transaction), [
            'cancel_reason' => '',
        ]);

        $response->assertSessionHasErrors(['cancel_reason']);
        $this->assertSame('pending', $transaction->fresh()->status);
    }

    public function test_kinerja_saya_shows_live_completed_metrics_without_eis_sync(): void
    {
        $staffUser = $this->buatUserStaf('Kasir A', 'kasir-a@example.test');
        $employee = $staffUser->employee;
        $customer = User::factory()->create(['role' => 'pelanggan']);

        $transaction = Transaction::query()->create([
            'user_id' => $customer->id,
            'employee_id' => $employee->id,
            'status' => Transaction::STATUS_PENDING,
            'total' => 150000,
            'payment_status' => 'pending',
            'payment_method' => 'midtrans',
            'date' => now(),
        ]);

        $this->actingAs($staffUser)->post(route('staff.transaksi.confirm', $transaction))->assertRedirect();
        $this->actingAs($staffUser)->post(route('staff.transaksi.complete', $transaction))->assertRedirect();

        $response = $this->actingAs($staffUser)->get(route('staff.eis.index', ['period' => now()->format('Y-m')]));

        $response->assertOk();
        $response->assertSee('Rp 150.000');
        $response->assertSee('Dari transaksi selesai');
        $response->assertDontSee('Data kinerja belum tersedia', false);

        $live = $response->viewData('live_metrics');
        $this->assertIsArray($live);
        $this->assertSame(1, (int) $live['transactions_count']);
        $this->assertSame(150000.0, (float) $live['total_sales']);

        // Nilai sama dengan hasil hitung ETL untuk staf/periode yang sama.
        $this->artisan('eis:sync')->assertExitCode(0);
        $dim = \App\Models\DimStaff::query()->where('id', $employee->id)->firstOrFail();
        $fact = app(EisService::class)->syncFactStaffDailyFor($employee, now()->format('Y-m'));
        $this->assertSame((int) $live['transactions_count'], (int) $fact['transactions_count']);
        $this->assertSame((float) $live['total_sales'], (float) $fact['total_sales']);
        $this->assertNotNull($dim);
    }

    public function test_kinerja_saya_shows_processing_and_pending_cards(): void
    {
        $staffUser = $this->buatUserStaf('Kasir B', 'kasir-b@example.test');
        $employee = $staffUser->employee;
        $customer = User::factory()->create(['role' => 'pelanggan']);

        Transaction::query()->create([
            'user_id' => $customer->id,
            'employee_id' => $employee->id,
            'status' => Transaction::STATUS_PENDING,
            'total' => 50000,
            'payment_status' => 'pending',
            'payment_method' => 'midtrans',
            'date' => now(),
        ]);
        Transaction::query()->create([
            'user_id' => $customer->id,
            'employee_id' => $employee->id,
            'status' => Transaction::STATUS_PROCESSING,
            'total' => 70000,
            'payment_status' => 'pending',
            'payment_method' => 'midtrans',
            'date' => now(),
        ]);

        $response = $this->actingAs($staffUser)->get(route('staff.eis.index', ['period' => now()->format('Y-m')]));

        $response->assertOk();
        $response->assertSee('Diproses (belum selesai)');
        $response->assertSee('Menunggu Konfirmasi');
        $live = $response->viewData('live_metrics');
        $this->assertSame(1, (int) $live['pending_count']);
        $this->assertSame(1, (int) $live['processing_count']);
        $this->assertSame(0, (int) $live['transactions_count']);
    }

    public function test_pagination_view_renders_compact_icons(): void
    {
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            items: collect(range(1, 15)),
            total: 40,
            perPage: 15,
            currentPage: 2,
            options: ['path' => '/dummy']
        );

        $elements = [[1 => '/dummy?page=1', 2 => '/dummy?page=2', 3 => '/dummy?page=3']];
        $html = view('pagination::bootstrap-5', ['paginator' => $paginator, 'elements' => $elements])->render();

        $this->assertStringContainsString('lm-pagination', $html);
        $this->assertStringContainsString('width="16"', $html);
        $this->assertStringContainsString('height="16"', $html);
        $this->assertStringContainsString('Sebelumnya', $html);
        $this->assertStringContainsString('Berikutnya', $html);
        $this->assertStringContainsString('lm-page-btn is-active', $html);

        // CSS kelas pagination/modal harus ada di CSS yang dimuat layout staf (la-mamora.css).
        $layoutCss = file_get_contents(public_path('css/la-mamora.css'));
        $this->assertStringContainsString('.lm-pagination', $layoutCss);
        $this->assertStringContainsString('.lm-page-btn', $layoutCss);
        $this->assertStringContainsString('.lm-confirm-modal', $layoutCss);
        $this->assertStringContainsString('.lm-confirm-modal.is-open', $layoutCss);
    }

    public function test_demo_login_panel_visible_on_login_and_home_when_enabled_and_hidden_when_off(): void
    {
        config()->set('demo.enabled', false);
        $this->get(route('login'))->assertOk()->assertDontSee('Login cepat 1 klik');
        $this->get('/')->assertOk()->assertDontSee('Login cepat 1 klik');

        config()->set('demo.enabled', true);
        config()->set('demo.password', 'secret-demo-pass');
        config()->set('demo.accounts.manager.email', 'manager@lamamora.test');
        config()->set('demo.accounts.staff.email', 'staff@lamamora.test');
        config()->set('demo.accounts.pelanggan.email', 'pelanggan@lamamora.test');

        $login = $this->get(route('login'));
        $login->assertOk();
        $login->assertSee('Login cepat 1 klik');
        $login->assertSee('demo-login/manager', false);

        $home = $this->get('/');
        $home->assertOk();
        $home->assertSee('Login cepat 1 klik');
        $home->assertSee('id="demoLoginWrap"', false);
        $home->assertSee('demo-login/pelanggan', false);
        $home->assertDontSee('secret-demo-pass');
    }

    private function buatUserStaf(string $name = 'Kasir Demo', string $email = 'kasir-demo@example.test'): User
    {
        $user = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'role' => 'staff',
            'password' => Hash::make('password'),
        ]);
        Employee::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'position' => 'Kasir',
        ]);

        return $user->fresh();
    }

    private function buatTransaksiPending(): Transaction
    {
        $customer = User::factory()->create(['role' => 'pelanggan']);

        return Transaction::query()->create([
            'user_id' => $customer->id,
            'employee_id' => null,
            'status' => Transaction::STATUS_PENDING,
            'payment_status' => 'pending',
            'payment_method' => 'midtrans',
            'total' => 99000,
            'date' => now(),
        ]);
    }
}
