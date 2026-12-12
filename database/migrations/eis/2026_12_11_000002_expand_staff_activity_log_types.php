<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'eis';

    public function up(): void
    {
        if (! Schema::connection($this->connection)->hasTable('staff_activity_logs')) {
            return;
        }

        $driver = Schema::connection($this->connection)->getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::connection($this->connection)->statement(
                "ALTER TABLE staff_activity_logs MODIFY activity_type ENUM('transaction_processed','transaction_confirmed','transaction_completed','transaction_cancelled','restock_requested','restock_decided','supplier_evaluated') NOT NULL"
            );

            return;
        }

        if ($driver === 'sqlite') {
            // SQLite tidak mendukung ALTER ENUM/CHECK secara langsung; rebuild tabel.
            DB::connection($this->connection)->statement('PRAGMA foreign_keys=OFF');
            DB::connection($this->connection)->statement("CREATE TABLE staff_activity_logs_new (
                id integer primary key autoincrement not null,
                employee_id integer not null,
                activity_type varchar not null check (activity_type in ('transaction_processed','transaction_confirmed','transaction_completed','transaction_cancelled','restock_requested','restock_decided','supplier_evaluated')),
                reference_type varchar(50),
                reference_id integer,
                occurred_at datetime not null,
                meta text,
                created_at datetime,
                updated_at datetime
            )");
            DB::connection($this->connection)->statement('INSERT INTO staff_activity_logs_new (id, employee_id, activity_type, reference_type, reference_id, occurred_at, meta, created_at, updated_at)
                SELECT id, employee_id, activity_type, reference_type, reference_id, occurred_at, meta, created_at, updated_at FROM staff_activity_logs');
            DB::connection($this->connection)->statement('DROP TABLE staff_activity_logs');
            DB::connection($this->connection)->statement('ALTER TABLE staff_activity_logs_new RENAME TO staff_activity_logs');
            DB::connection($this->connection)->statement('CREATE INDEX staff_activity_logs_employee_occurred_index ON staff_activity_logs (employee_id, occurred_at)');
            DB::connection($this->connection)->statement('CREATE UNIQUE INDEX staff_activity_logs_idempotency_unique ON staff_activity_logs (employee_id, activity_type, reference_type, reference_id)');
            DB::connection($this->connection)->statement('PRAGMA foreign_keys=ON');
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: nilai enum tambahan aman dibiarkan.
    }
};
