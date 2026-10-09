<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Disponibilités (PRA-03) : semaine type, absences et fermetures. Le non-chevauchement (RG-05) et le
 * rattachement aux cliniques sont garantis par PostgreSQL, pas seulement par le code.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('disponibilites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('praticien_id')->constrained('praticiens')->cascadeOnDelete();
            $table->unsignedBigInteger('clinique_id');
            $table->unsignedTinyInteger('jour_semaine');
            $table->unsignedSmallInteger('debut_minutes');
            $table->unsignedSmallInteger('fin_minutes');
            $table->timestampsTz();

            // Une plage n'est ouverte que dans une clinique de rattachement ; un rattachement encore
            // utilisé ne peut pas être retiré.
            $table->foreign(['praticien_id', 'clinique_id'])
                ->references(['praticien_id', 'clinique_id'])
                ->on('clinique_praticien')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE disponibilites ADD CONSTRAINT disponibilites_bornes_check CHECK (
            jour_semaine BETWEEN 1 AND 7
            AND debut_minutes < fin_minutes
            AND debut_minutes >= 420 AND fin_minutes <= 1260
            AND debut_minutes % 5 = 0 AND fin_minutes % 5 = 0)');
        DB::statement('ALTER TABLE disponibilites ADD CONSTRAINT disponibilites_no_overlap EXCLUDE USING gist (
            praticien_id WITH =, jour_semaine WITH =, int4range(debut_minutes, fin_minutes) WITH &&)');

        // Aucune colonne « motif » : un motif d'absence peut être une donnée de santé du praticien.
        Schema::create('absences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('praticien_id')->constrained('praticiens')->cascadeOnDelete();
            $table->foreignId('clinique_id')->nullable()->constrained('cliniques')->restrictOnDelete();
            $table->timestampTz('debut');
            $table->timestampTz('fin');
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE absences ADD CONSTRAINT absences_periode_check CHECK (debut < fin)');
        DB::statement('ALTER TABLE absences ADD CONSTRAINT absences_no_overlap EXCLUDE USING gist (
            praticien_id WITH =, tstzrange(debut, fin) WITH &&)');

        Schema::create('fermetures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinique_id')->constrained('cliniques')->restrictOnDelete();
            $table->date('date');
            $table->string('libelle', 120);
            $table->timestampsTz();
            $table->unique(['clinique_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fermetures');
        Schema::dropIfExists('absences');
        Schema::dropIfExists('disponibilites');
    }
};
