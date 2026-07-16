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
        Schema::create('resultats_semestres', function (Blueprint $table) {
            $table->integer('id_resultat_semestre', true);
            $table->integer('id_etudiant');
            $table->integer('id_semestre')->index('id_semestre');
            $table->decimal('moyenne_semestre', 5)->nullable();
            $table->integer('credits_total')->nullable()->default(0);
            $table->boolean('valide')->nullable()->default(false);
            $table->string('decision', 50)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['id_etudiant', 'id_semestre'], 'unique_res_sem');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resultats_semestres');
    }
};
