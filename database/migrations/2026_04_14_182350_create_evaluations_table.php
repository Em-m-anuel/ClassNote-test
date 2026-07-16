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
        Schema::create('evaluations', function (Blueprint $table) {
            $table->integer('id_evaluation', true);
            $table->integer('id_etudiant');
            $table->integer('id_matiere')->index('id_matiere');
            $table->enum('type', ['CC', 'Examen', 'Rattrapage']);
            $table->decimal('note', 5)->nullable();
            $table->timestamp('date_saisie')->useCurrent();
            $table->integer('id_utilisateur_saisie')->nullable()->index('id_utilisateur_saisie');
            $table->boolean('active')->nullable()->default(true);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['id_etudiant', 'id_matiere', 'type'], 'unique_eval');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('evaluations');
    }
};
