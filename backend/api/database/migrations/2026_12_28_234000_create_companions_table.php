<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Relación de compañeros mutua: por cada pareja se guardan dos filas,
     * (A, B) y (B, A). Eliminar la relación borra ambas.
     */
    public function up(): void
    {
        Schema::create('companions', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('companion_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['user_id', 'companion_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('companions');
    }
};
