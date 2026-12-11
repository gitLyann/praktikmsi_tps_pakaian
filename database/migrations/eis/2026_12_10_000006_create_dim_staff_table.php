<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'eis';

    public function up(): void
    {
        Schema::connection($this->connection)->create('dim_staff', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary(); // employee_id dari database utama
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('name');
            $table->string('jabatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('dim_staff');
    }
};
