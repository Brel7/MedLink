<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dossier médical (PRA-05, PRA-06) : comptes-rendus versionnés (RG-10) et documents publiés au
 * patient (RG-06). Contenus et titres sont chiffrés par l'application ; les fichiers vivent sur disque.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comptes_rendus', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('praticien_id')->constrained('praticiens')->restrictOnDelete();
            $table->foreignId('rendez_vous_id')->nullable()->constrained('rendez_vous')->restrictOnDelete();
            $table->timestampsTz();

            $table->index('patient_id');
        });

        Schema::create('compte_rendu_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compte_rendu_id')->constrained('comptes_rendus')->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->text('contenu');
            $table->timestampTz('created_at');

            $table->unique(['compte_rendu_id', 'numero']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('praticien_id')->constrained('praticiens')->restrictOnDelete();
            $table->string('type', 20);
            $table->text('titre');
            $table->string('format', 10);
            $table->unsignedBigInteger('taille');
            $table->char('empreinte', 64);
            $table->string('chemin')->unique();
            $table->timestampTz('publie_le')->nullable();
            $table->timestampTz('retire_le')->nullable();
            $table->foreignId('retire_par_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['patient_id', 'publie_le']);
        });

        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_type_check CHECK (type IN ('resultat', 'document'))");
        DB::statement("ALTER TABLE documents ADD CONSTRAINT documents_format_check CHECK (format IN ('pdf', 'jpeg', 'png'))");
        DB::statement('ALTER TABLE documents ADD CONSTRAINT documents_retrait_check CHECK ((retire_le IS NULL) = (retire_par_user_id IS NULL))');
        DB::statement('ALTER TABLE documents ADD CONSTRAINT documents_retrait_publie_check CHECK (retire_le IS NULL OR publie_le IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('compte_rendu_versions');
        Schema::dropIfExists('comptes_rendus');
    }
};
