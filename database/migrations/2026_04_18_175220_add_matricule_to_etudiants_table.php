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
        Schema::table('etudiants', function (Illuminate\Database\Schema\Blueprint $table) {
            // On ajoute la colonne après 'lieu_naissance'
            $table->string('matricule', 100)->nullable()->default(null)->after('lieu_naissance');
        });
    }

    public function down(): void
    {
        Schema::table('etudiants', function (Illuminate\Database\Schema\Blueprint $table) {
            // Indispensable pour pouvoir annuler la migration si besoin
            $table->dropColumn('matricule');
        });
    }
};
