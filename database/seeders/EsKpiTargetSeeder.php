<?php

namespace Database\Seeders;

use App\Models\EsKpiTarget;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Target KPI ES untuk bulan ini dan bulan lalu (idempoten).
 *
 * Angka contoh dibuat proporsional dengan data demo (DssDemoTransactionSeeder)
 * agar kartu KPI tidak selalu berstatus "Kritis" saat pertama kali dibuka.
 */
class EsKpiTargetSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = User::query()->where('role', 'admin')->value('id');

        $targets = [
            now()->subMonth()->format('Y-m') => [
                'revenue_target' => 15000000,
                'transaction_target' => 120,
                'avg_order_value_target' => 125000,
                'max_cancellation_rate' => 10,
            ],
            now()->format('Y-m') => [
                'revenue_target' => 20000000,
                'transaction_target' => 150,
                'avg_order_value_target' => 130000,
                'max_cancellation_rate' => 10,
            ],
        ];

        foreach ($targets as $period => $values) {
            EsKpiTarget::query()->updateOrCreate(
                ['period' => $period],
                $values + ['created_by' => $adminId]
            );
        }
    }
}
