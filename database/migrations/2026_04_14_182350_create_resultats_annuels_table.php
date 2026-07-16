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
        Schema::create('resultats_annuels', function (Blueprint $table) {
            $table->integer('id_resultat_annuel', true);
            $table->integer('id_etudiant');
            $table->integer('id_annee')->index('id_annee');
            $table->decimal('moyenne_annuelle', 5)->nullable();
            $table->integer('credits_total')->nullable()->default(0);
            $table->string('decision_jury', 50)->nullable();
            $table->string('mention', 20)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['id_etudiant', 'id_annee'], 'unique_res_ann');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('resultats_annuels');
    }
};
