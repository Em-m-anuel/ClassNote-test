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
        Schema::create('moyennes_ues', function (Blueprint $table) {
            $table->integer('id_moyenne_ue', true);
            $table->integer('id_etudiant');
            $table->integer('id_ue')->index('id_ue');
            $table->decimal('moyenne', 5)->nullable();
            $table->integer('credits_acquis')->nullable()->default(0);
            $table->boolean('compense')->nullable()->default(false);
            $table->boolean('acquise')->nullable()->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrentOnUpdate()->useCurrent();

            $table->unique(['id_etudiant', 'id_ue'], 'unique_moy_ue');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('moyennes_ues');
    }
};
