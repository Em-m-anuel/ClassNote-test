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
        Schema::create('moyennes_matieres', function (Blueprint $table) {
            $table->integer('id_moyenne_matiere', true);
            $table->integer('id_etudiant');
            $table->integer('id_matiere')->index('id_matiere');
            $table->decimal('note_cc', 5)->nullable();
            $table->decimal('note_examen', 5)->nullable();
            $table->decimal('note_rattrapage', 5)->nullable();
            $table->decimal('penalite_absence', 5)->nullable()->default(0);
            $table->decimal('moyenne', 5)->nullable();
            $table->boolean('rattrapage_utilise')->nullable()->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['id_etudiant', 'id_matiere'], 'unique_moy_mat');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('moyennes_matieres');
    }
};
