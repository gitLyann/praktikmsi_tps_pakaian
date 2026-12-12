<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\DemoTransactionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoTransactionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_transaction_seeder_is_idempotent_and_creates_mixed_statuses(): void
    {
        // Prasyarat minimal
        User::factory()->create(['role' => 'pelanggan', 'name' => 'Pelanggan Demo']);
        $staffUser = User::factory()->create(['role' => 'staff', 'name' => 'Staf Demo']);
        Employee::query()->create(['user_id' => $staffUser->id, 'name' => 'Staf Demo', 'position' => 'Kasir']);
        $cat = Category::query()->create(['name' => 'Umum']);
        Product::query()->create(['category_id' => $cat->id, 'name' => 'Produk A', 'type' => 'Kaos', 'price' => 10000, 'stock' => 50, 'size' => 'M', 'color' => 'Hitam']);
        Product::query()->create(['category_id' => $cat->id, 'name' => 'Produk B', 'type' => 'Kaos', 'price' => 20000, 'stock' => 50, 'size' => 'L', 'color' => 'Putih']);

        $this->seed(DemoTransactionSeeder::class);
        $first = Transaction::query()->count();
        $this->assertGreaterThanOrEqual(40, $first);

        $this->seed(DemoTransactionSeeder::class);
        $this->assertSame($first, Transaction::query()->count());

        $this->assertGreaterThan(0, Transaction::query()->where('status', Transaction::STATUS_PENDING)->count());
        $this->assertGreaterThan(0, Transaction::query()->where('status', Transaction::STATUS_PROCESSING)->count());
        $this->assertGreaterThan(0, Transaction::query()->where('status', Transaction::STATUS_COMPLETED)->count());
        $this->assertGreaterThan(0, Transaction::query()->where('status', Transaction::STATUS_CANCELLED)->count());

        // completed/processing/cancelled punya employee_id, pending tidak
        $this->assertSame(0, Transaction::query()->where('status', Transaction::STATUS_PENDING)->whereNotNull('employee_id')->count());
        $this->assertSame(0, Transaction::query()->where('status', Transaction::STATUS_COMPLETED)->whereNull('employee_id')->count());
    }
}
