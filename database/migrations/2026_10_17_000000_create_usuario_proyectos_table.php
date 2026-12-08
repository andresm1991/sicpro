<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('usuario_proyectos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->references('id')->on('usuarios')->onDelete('cascade');
            $table->foreignId('proyecto_id')->references('id')->on('proyectos')->onDelete('cascade');
            // '' = acceso al proyecto completo; con valor = sólo a ese subproyecto.
            $table->string('subproyecto')->default('');
            $table->timestamps();

            $table->unique(['usuario_id', 'proyecto_id', 'subproyecto']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('usuario_proyectos');
    }
};
