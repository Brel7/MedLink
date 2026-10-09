<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiel (ADM-03) : cliniques, spécialités, fiches praticiens et rattachements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliniques', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 120);
            $table->string('ville', 120);
            $table->string('adresse', 255)->nullable();
            $table->string('couleur', 7);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('specialites', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 120)->unique();
            $table->unsignedSmallInteger('duree_minutes');
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        // Durée fixée par la Direction (CDC §3.4) : 10 à 120 min, par pas de 5.
        DB::statement('ALTER TABLE specialites ADD CONSTRAINT specialites_duree_check
            CHECK (duree_minutes BETWEEN 10 AND 120 AND duree_minutes % 5 = 0)');

        Schema::create('praticiens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('specialite_id')->constrained('specialites')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('clinique_praticien', function (Blueprint $table) {
            $table->foreignId('praticien_id')->constrained('praticiens')->cascadeOnDelete();
            $table->foreignId('clinique_id')->constrained('cliniques')->restrictOnDelete();
            $table->primary(['praticien_id', 'clinique_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinique_praticien');
        Schema::dropIfExists('praticiens');
        Schema::dropIfExists('specialites');
        Schema::dropIfExists('cliniques');
    }
};
