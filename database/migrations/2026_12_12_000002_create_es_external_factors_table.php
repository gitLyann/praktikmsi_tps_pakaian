<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('es_external_factors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('category', 50)->default('lainnya');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('impact', 20)->default('neutral');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('es_external_factors');
    }
};
