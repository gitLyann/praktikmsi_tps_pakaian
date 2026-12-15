<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Harga pokok/HPP produk (nullable).
     *
     * Diisi/ diperbarui otomatis dari harga restock terakhir yang disetujui
     * saat produk belum punya harga pokok. Nilai ini dipakai untuk KPI margin
     * laba kotor di Dashboard Eksekutif.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('cost_price', 12, 2)->nullable()->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('cost_price');
        });
    }
};
