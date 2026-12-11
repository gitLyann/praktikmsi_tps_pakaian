<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'eis';

    public function up(): void
    {
        if (! Schema::connection($this->connection)->hasTable('eis_criteria')) {
            return;
        }

        $rows = DB::connection($this->connection)->table('eis_criteria')->orderBy('id')->get();
        if ($rows->isEmpty()) {
            return;
        }

        $sum = (float) $rows->sum(fn ($row) => (float) $row->weight);
        if ($sum <= 0) {
            return;
        }

        // Normalisasi defensif agar total bobot = 1 (100%) untuk SAW.
        // Tidak insert baris baru; tidak mengubah kolom/skema.
        if (abs($sum - 1.0) > 0.0001) {
            $now = now();
            foreach ($rows as $row) {
                DB::connection($this->connection)->table('eis_criteria')->where('id', $row->id)->update([
                    'weight' => round(((float) $row->weight) / $sum, 6),
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Tidak ada perubahan skema; normalisasi bobot tidak di-rollback otomatis.
    }
};
