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
        Schema::table('evaluations', function (Blueprint $table) {
            $table->foreign(['id_etudiant'], 'evaluations_ibfk_1')->references(['id_etudiant'])->on('etudiants')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['id_matiere'], 'evaluations_ibfk_2')->references(['id_matiere'])->on('matieres')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['id_utilisateur_saisie'], 'evaluations_ibfk_3')->references(['id_utilisateur'])->on('utilisateurs')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('evaluations', function (Blueprint $table) {
            $table->dropForeign('evaluations_ibfk_1');
            $table->dropForeign('evaluations_ibfk_2');
            $table->dropForeign('evaluations_ibfk_3');
        });
    }
};
