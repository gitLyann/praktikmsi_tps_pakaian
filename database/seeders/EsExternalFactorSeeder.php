<?php

namespace Database\Seeders;

use App\Models\EsExternalFactor;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Contoh faktor eksternal ES (idempoten: dicocokkan lewat nama).
 *
 * Rentang tanggal relatif terhadap hari ini supaya penanda di grafik tren
 * dan daftar "faktor yang sedang berlaku" langsung terlihat saat demo.
 */
class EsExternalFactorSeeder extends Seeder
{
    public function run(): void
    {
        $adminId = User::query()->where('role', 'admin')->value('id');

        $factors = [
            [
                'name' => 'Promo Akhir Tahun',
                'category' => 'promo',
                'start_date' => now()->subDays(14)->toDateString(),
                'end_date' => now()->addDays(14)->toDateString(),
                'impact' => 'positive',
                'description' => 'Diskon musiman meningkatkan jumlah transaksi.',
            ],
            [
                'name' => 'Musim Hujan',
                'category' => 'musim',
                'start_date' => now()->subDays(30)->toDateString(),
                'end_date' => now()->addDays(30)->toDateString(),
                'impact' => 'negative',
                'description' => 'Kunjungan pelanggan ke toko menurun.',
            ],
            [
                'name' => 'Hari Libur Nasional',
                'category' => 'libur',
                'start_date' => now()->addDays(7)->toDateString(),
                'end_date' => now()->addDays(8)->toDateString(),
                'impact' => 'neutral',
                'description' => 'Operasional toko mengikuti jadwal hari libur.',
            ],
        ];

        foreach ($factors as $factor) {
            EsExternalFactor::query()->updateOrCreate(
                ['name' => $factor['name']],
                $factor + ['created_by' => $adminId]
            );
        }
    }
}
