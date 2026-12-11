<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateEisForTesting();
    }

    protected function migrateEisForTesting(): void
    {
        if (! config('database.connections.eis')) {
            return;
        }

        // Migration folder EIS dipisah (database/migrations/eis) dan memakai koneksi "eis".
        // Test memakai sqlite :memory: untuk kedua koneksi (phpunit.xml), jadi schema EIS
        // perlu dimigrasikan eksplisit ke koneksi eis.
        if (! Schema::connection('eis')->hasTable('etl_runs')) {
            Artisan::call('migrate', [
                '--database' => 'eis',
                '--path' => 'database/migrations/eis',
                '--force' => true,
            ]);

            return;
        }

        // Isolasi antar test (koneksi eis terpisah dari koneksi default yang di-refresh trait).
        Schema::connection('eis')->disableForeignKeyConstraints();
        foreach ([
            'fact_staff_daily',
            'dim_staff',
            'etl_runs',
            'staff_activity_logs',
            'eis_exceptions',
            'staff_performance_snapshots',
            'staff_targets',
            'eis_criteria',
        ] as $table) {
            if (Schema::connection('eis')->hasTable($table)) {
                DB::connection('eis')->table($table)->delete();
            }
        }
        Schema::connection('eis')->enableForeignKeyConstraints();
    }
}
