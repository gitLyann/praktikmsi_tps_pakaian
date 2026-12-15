<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expert_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expert_attribute_id')->constrained('expert_attributes')->cascadeOnDelete();
            $table->string('code');
            $table->string('label');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['expert_attribute_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expert_options');
    }
};
