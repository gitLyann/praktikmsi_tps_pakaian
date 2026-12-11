<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'eis';

    public function up(): void
    {
        Schema::connection($this->connection)->create('eis_exceptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('period', 7);
            $table->string('type', 80);
            $table->enum('severity', ['danger', 'warning', 'info']);
            $table->text('message');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index('employee_id');
            $table->unique(['employee_id', 'period', 'type'], 'eis_exceptions_employee_period_type_unique');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('eis_exceptions');
    }
};
