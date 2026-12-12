<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoLoginAndManagerLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_shows_manager_label_in_topbar_and_sidebar(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Boss']);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Manager');
        $response->assertDontSee('>Admin<', false);
        $response->assertDontSee('Dashboard Admin');
    }

    public function test_settings_page_shows_manager_label_for_admin_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get(route('settings.index'));

        $response->assertOk();
        $response->assertSee('Manager');
    }

    public function test_existing_routes_keep_expected_access_control(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $customer = User::factory()->create(['role' => 'pelanggan']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($staff)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.dashboard'))->assertForbidden();

        auth()->logout();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_rename_admin_demo_command_dry_run_does_not_change_data(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Admin',
            'email' => 'admin@lamamora.test',
            'role' => 'admin',
        ]);

        $this->artisan('users:rename-admin-demo', ['--dry-run' => true])
            ->expectsOutputToContain('Dry-run')
            ->assertExitCode(0);

        $user->refresh();
        $this->assertSame('Old Admin', $user->name);
        $this->assertSame('admin@lamamora.test', $user->email);
        $this->assertSame('admin', $user->role);
    }

    public function test_rename_admin_demo_command_renames_and_is_idempotent(): void
    {
        config()->set('demo.accounts.manager.email', 'manager@lamamora.test');
        config()->set('demo.accounts.manager.name', 'Manager La Mamora');

        $user = User::factory()->create([
            'name' => 'Old Admin',
            'email' => 'admin@lamamora.test',
            'role' => 'admin',
        ]);

        $this->artisan('users:rename-admin-demo')->assertExitCode(0);

        $user->refresh();
        $this->assertSame('Manager La Mamora', $user->name);
        $this->assertSame('manager@lamamora.test', $user->email);
        $this->assertSame('admin', $user->role);

        $this->artisan('users:rename-admin-demo')
            ->expectsOutputToContain('idempoten')
            ->assertExitCode(0);

        $this->assertSame(1, User::query()->where('email', 'manager@lamamora.test')->count());
    }

    public function test_demo_login_routes_return_404_and_panel_hidden_when_disabled(): void
    {
        config()->set('demo.enabled', false);
        config()->set('demo.password', 'secret-demo-pass');

        $response = $this->get(route('login'));
        $response->assertOk();
        $response->assertDontSee('Login cepat 1 klik');
        $response->assertDontSee('demo-login');

        $this->post(route('demo.login', ['role' => 'manager']))->assertNotFound();
        $this->post(route('demo.login', ['role' => 'staff']))->assertNotFound();
        $this->post(route('demo.login', ['role' => 'pelanggan']))->assertNotFound();
    }

    public function test_demo_login_buttons_login_each_role_and_redirect_when_enabled(): void
    {
        config()->set('demo.enabled', true);
        config()->set('demo.password', 'secret-demo-pass');
        config()->set('demo.accounts.manager.email', 'manager@lamamora.test');
        config()->set('demo.accounts.staff.email', 'staff@lamamora.test');
        config()->set('demo.accounts.pelanggan.email', 'pelanggan@lamamora.test');

        $manager = User::factory()->create([
            'name' => 'Manager Demo',
            'email' => 'manager@lamamora.test',
            'password' => Hash::make('secret-demo-pass'),
            'role' => 'admin',
        ]);
        $staff = User::factory()->create([
            'name' => 'Staf Demo',
            'email' => 'staff@lamamora.test',
            'password' => Hash::make('secret-demo-pass'),
            'role' => 'staff',
        ]);
        Employee::query()->create([
            'user_id' => $staff->id,
            'name' => $staff->name,
            'position' => 'Kasir Demo',
        ]);
        User::factory()->create([
            'name' => 'Pelanggan Demo',
            'email' => 'pelanggan@lamamora.test',
            'password' => Hash::make('secret-demo-pass'),
            'role' => 'pelanggan',
        ]);

        $loginPage = $this->get(route('login'));
        $loginPage->assertOk();
        $loginPage->assertSee('Login cepat 1 klik');
        $loginPage->assertSee('Manager');
        $loginPage->assertSee('Staf');
        $loginPage->assertSee('Pelanggan');
        $loginPage->assertDontSee('secret-demo-pass');
        $loginPage->assertDontSee('DEMO_PASSWORD');

        $this->post(route('demo.login', ['role' => 'manager']))
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($manager);
        $this->post(route('logout'));

        $this->post(route('demo.login', ['role' => 'staff']))
            ->assertRedirect(route('staff.dashboard'));
        $this->assertAuthenticatedAs($staff->fresh());
        $this->post(route('logout'));

        $pelanggan = User::query()->where('email', 'pelanggan@lamamora.test')->firstOrFail();
        $this->post(route('demo.login', ['role' => 'pelanggan']))
            ->assertRedirect('/toko');
        $this->assertAuthenticatedAs($pelanggan);
    }

    public function test_demo_login_rejects_invalid_role(): void
    {
        config()->set('demo.enabled', true);
        config()->set('demo.password', 'secret-demo-pass');

        $this->post('/demo-login/admin')->assertNotFound();
        $this->post('/demo-login/owner')->assertNotFound();
    }
}
