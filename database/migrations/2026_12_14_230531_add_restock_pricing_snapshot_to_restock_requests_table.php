<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Snapshot harga/lead time saat pengajuan restock dibuat.
     *
     * Kolom harga standar per pemasok per produk tetap di product_suppliers
     * (tidak diduplikasi). Kolom ini hanya menyimpan nilai yang dipakai pada
     * pengajuan agar riwayat approval tidak berubah saat harga master diubah.
     */
    public function up(): void
    {
        Schema::table('restock_requests', function (Blueprint $table) {
            $table->decimal('supplier_unit_cost', 12, 2)->nullable()->after('supplier_id');
            $table->unsignedInteger('supplier_lead_time_days')->nullable()->after('supplier_unit_cost');
            $table->decimal('standard_unit_cost', 12, 2)->nullable()->after('supplier_lead_time_days');
            $table->text('supplier_price_note')->nullable()->after('standard_unit_cost');
        });
    }

    public function down(): void
    {
        Schema::table('restock_requests', function (Blueprint $table) {
            $table->dropColumn([
                'supplier_unit_cost',
                'supplier_lead_time_days',
                'standard_unit_cost',
                'supplier_price_note',
            ]);
        });
    }
};
