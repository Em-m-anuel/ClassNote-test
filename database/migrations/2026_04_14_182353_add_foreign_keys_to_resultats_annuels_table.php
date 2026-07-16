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
        Schema::table('resultats_annuels', function (Blueprint $table) {
            $table->foreign(['id_etudiant'], 'resultats_annuels_ibfk_1')->references(['id_etudiant'])->on('etudiants')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['id_annee'], 'resultats_annuels_ibfk_2')->references(['id_annee'])->on('annees_universitaires')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('resultats_annuels', function (Blueprint $table) {
            $table->dropForeign('resultats_annuels_ibfk_1');
            $table->dropForeign('resultats_annuels_ibfk_2');
        });
    }
};
