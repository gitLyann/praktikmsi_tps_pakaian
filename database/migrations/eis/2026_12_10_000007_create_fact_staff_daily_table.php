<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'eis';

    public function up(): void
    {
        Schema::connection($this->connection)->create('fact_staff_daily', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal');
            $table->unsignedBigInteger('staff_id');
            $table->unsignedInteger('transaksi_dilayani')->default(0);
            $table->unsignedInteger('restock_diajukan')->default(0);
            $table->unsignedInteger('restock_disetujui')->default(0);
            $table->decimal('omzet_dilayani', 14, 2)->default(0);
            $table->timestamps();

            $table->index('staff_id');
            $table->unique(['tanggal', 'staff_id'], 'fact_staff_daily_tanggal_staff_unique');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('fact_staff_daily');
    }
};
