<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('eis:migrate-legacy {--dry-run : Hanya tampilkan jumlah baris, tanpa menyalin data}')]
#[Description('Salin data EIS lama dari database utama ke database eis (idempotent, tidak menghapus tabel lama).')]
class EisMigrateLegacyCommand extends Command
{
    /**
     * Tabel EIS yang dipindahkan (nama sama di DB utama dan DB eis).
     *
     * @var list<string>
     */
    private array $tables = [
        'eis_criteria',
        'staff_targets',
        'staff_activity_logs',
        'staff_performance_snapshots',
        'eis_exceptions',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $main = DB::connection(config('database.default'));
        $eis = DB::connection('eis');

        $rows = [];
        foreach ($this->tables as $table) {
            $mainExists = Schema::connection($main->getName())->hasTable($table);
            $eisExists = Schema::connection('eis')->hasTable($table);
            $mainCount = $mainExists ? (int) $main->table($table)->count() : null;
            $eisCountBefore = $eisExists ? (int) $eis->table($table)->count() : null;

            $copied = 0;
            if (! $dryRun && $mainExists && $eisExists) {
                $copied = $this->copyTable($table, $main, $eis);
            }

            $eisCountAfter = $eisExists ? (int) $eis->table($table)->count() : null;

            $rows[] = [
                'table' => $table,
                'main' => $mainCount === null ? '(tidak ada)' : (string) $mainCount,
                'eis_before' => $eisCountBefore === null ? '(tidak ada)' : (string) $eisCountBefore,
                'eis_after' => $eisCountAfter === null ? '(tidak ada)' : (string) $eisCountAfter,
                'copied' => $dryRun ? '-' : (string) $copied,
            ];
        }

        $this->line($dryRun ? 'DRY RUN - tidak ada data yang disalin.' : 'Pemindahan data EIS selesai (tabel lama TIDAK dihapus).');
        $this->table(['Tabel', 'Baris DB utama', 'Baris DB eis (sebelum)', 'Baris DB eis (sesudah)', 'Disalin/Upsert'], $rows);

        return self::SUCCESS;
    }

    private function copyTable(string $table, Connection $main, Connection $eis): int
    {
        $copied = 0;

        $main->table($table)->orderBy('id')->chunk(200, function ($chunk) use ($table, $eis, &$copied) {
            foreach ($chunk as $row) {
                $payload = (array) $row;
                // Idempotent: upsert berdasarkan primary key id.
                $eis->table($table)->updateOrInsert(['id' => $payload['id']], $payload);
                $copied++;
            }
        });

        return $copied;
    }
}
