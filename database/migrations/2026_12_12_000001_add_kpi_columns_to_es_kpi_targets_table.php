<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('es_kpi_targets', function (Blueprint $table) {
            $table->unsignedInteger('transaction_target')->nullable()->after('revenue_target');
            $table->decimal('avg_order_value_target', 14, 2)->nullable()->after('transaction_target');
            $table->decimal('max_cancellation_rate', 5, 2)->nullable()->after('avg_order_value_target');
        });
    }

    public function down(): void
    {
        Schema::table('es_kpi_targets', function (Blueprint $table) {
            $table->dropColumn(['transaction_target', 'avg_order_value_target', 'max_cancellation_rate']);
        });
    }
};
