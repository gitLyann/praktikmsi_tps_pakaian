<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder demo transaksi untuk menguji alur konfirmasi staf & EIS.
 *
 * Idempoten: memakai marker `payment_method` = 'demo_seed' dan rentang 60 hari terakhir.
 * Tidak dipanggil otomatis. Tidak mengubah stok produk (stok tidak minus).
 */
class DemoTransactionSeeder extends Seeder
{
    private const MARKER = 'demo_seed';

    private const DAYS = 60;

    private const TARGET = 40;

    public function run(): void
    {
        $from = now()->subDays(self::DAYS)->startOfDay();

        $existing = Transaction::query()
            ->where('payment_method', self::MARKER)
            ->where('date', '>=', $from)
            ->count();

        if ($existing >= self::TARGET) {
            $this->command?->info('DemoTransactionSeeder: sudah ada '.$existing.' transaksi demo, dilewati (idempoten).');

            return;
        }

        $products = Product::query()->orderBy('id')->get();
        $staff = Employee::query()->orderBy('id')->get();
        $customers = User::query()->where('role', 'pelanggan')->orderBy('id')->get();

        if ($products->isEmpty() || $staff->isEmpty() || $customers->isEmpty()) {
            $this->command?->warn('DemoTransactionSeeder: butuh produk, staf (employees), dan pelanggan. Dilewati.');

            return;
        }

        $statuses = [
            Transaction::STATUS_COMPLETED,
            Transaction::STATUS_COMPLETED,
            Transaction::STATUS_COMPLETED,
            Transaction::STATUS_PROCESSING,
            Transaction::STATUS_PENDING,
            Transaction::STATUS_CANCELLED,
        ];

        mt_srand(20261211);
        $created = 0;

        for ($i = 0; $i < self::TARGET; $i++) {
            $date = now()->subDays(random_int(0, self::DAYS - 1))->setTime(random_int(8, 20), random_int(0, 59), 0);
            $status = $statuses[$i % count($statuses)];
            $customer = $customers[$i % $customers->count()];
            $employee = $staff[$i % $staff->count()];

            $customerId = $this->resolveCustomerId($customer);
            $employeeId = in_array($status, [Transaction::STATUS_PROCESSING, Transaction::STATUS_COMPLETED, Transaction::STATUS_CANCELLED], true)
                ? (int) $employee->id
                : null;
            // pending tetap employee_id null
            if ($status === Transaction::STATUS_PENDING) {
                $employeeId = null;
            }

            $confirmedAt = null;
            $completedAt = null;
            $cancelledAt = null;
            $cancelReason = null;
            $cancelledBy = null;

            if (in_array($status, [Transaction::STATUS_PROCESSING, Transaction::STATUS_COMPLETED, Transaction::STATUS_CANCELLED], true)) {
                $confirmedAt = (clone $date)->addHours(random_int(1, 6));
            }
            if ($status === Transaction::STATUS_COMPLETED) {
                $completedAt = (clone $date)->addHours(random_int(7, 24));
            }
            if ($status === Transaction::STATUS_CANCELLED) {
                $cancelledAt = (clone $date)->addHours(random_int(2, 10));
                $cancelReason = 'Dibatalkan oleh staf (data demo).';
                $cancelledBy = $employee->user_id;
            }

            $total = 0;
            $detailCount = random_int(1, min(3, $products->count()));
            $picked = $products->shuffle()->take($detailCount);

            $transaction = Transaction::unguarded(fn () => Transaction::create([
                'customer_id' => $customerId,
                'employee_id' => $employeeId,
                'date' => $date,
                'total' => 0,
                'payment_method' => self::MARKER,
                'status' => $status,
                'confirmed_at' => $confirmedAt,
                'completed_at' => $completedAt,
                'cancelled_at' => $cancelledAt,
                'cancelled_by' => $cancelledBy,
                'cancel_reason' => $cancelReason,
                'created_at' => $date,
                'updated_at' => $completedAt ?? $cancelledAt ?? $confirmedAt ?? $date,
            ]));

            foreach ($picked as $product) {
                $qty = random_int(1, 3);
                $subtotal = (float) $product->price * $qty;
                TransactionDetail::unguarded(fn () => TransactionDetail::create([
                    'transaction_id' => $transaction->id,
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'subtotal' => $subtotal,
                    'created_at' => $date,
                    'updated_at' => $date,
                ]));
                $total += $subtotal;
            }

            $transaction->forceFill(['total' => $total])->save();
            $created++;
        }

        $this->command?->info('DemoTransactionSeeder: membuat '.$created.' transaksi demo ('.self::DAYS.' hari terakhir).');
    }

    private function resolveCustomerId(User $user): int
    {
        $driver = DB::connection()->getDriverName();
        $ref = null;

        if ($driver === 'sqlite') {
            foreach (DB::select("PRAGMA foreign_key_list('transactions')") as $row) {
                if (($row->from ?? null) === 'customer_id') {
                    $ref = $row->table ?? null;
                    break;
                }
            }
        } else {
            $row = DB::selectOne(
                "SELECT REFERENCED_TABLE_NAME AS ref_table FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'customer_id' AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1"
            );
            $ref = $row->ref_table ?? null;
        }

        if ($ref === 'users') {
            return (int) $user->id;
        }

        // default: customers table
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
}
