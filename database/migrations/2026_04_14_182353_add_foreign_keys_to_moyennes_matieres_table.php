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
        Schema::table('moyennes_matieres', function (Blueprint $table) {
            $table->foreign(['id_etudiant'], 'moyennes_matieres_ibfk_1')->references(['id_etudiant'])->on('etudiants')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['id_matiere'], 'moyennes_matieres_ibfk_2')->references(['id_matiere'])->on('matieres')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('moyennes_matieres', function (Blueprint $table) {
            $table->dropForeign('moyennes_matieres_ibfk_1');
            $table->dropForeign('moyennes_matieres_ibfk_2');
        });
    }
};
