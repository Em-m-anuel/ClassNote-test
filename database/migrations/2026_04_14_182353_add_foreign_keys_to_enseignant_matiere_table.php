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
        Schema::table('enseignant_matiere', function (Blueprint $table) {
            $table->foreign(['id_utilisateur'], 'enseignant_matiere_ibfk_1')->references(['id_utilisateur'])->on('utilisateurs')->onUpdate('restrict')->onDelete('restrict');
            $table->foreign(['id_matiere'], 'enseignant_matiere_ibfk_2')->references(['id_matiere'])->on('matieres')->onUpdate('restrict')->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('enseignant_matiere', function (Blueprint $table) {
            $table->dropForeign('enseignant_matiere_ibfk_1');
            $table->dropForeign('enseignant_matiere_ibfk_2');
        });
    }
};
