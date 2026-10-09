<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Temps de trajet entre cliniques : deux plages d'un même praticien, le même jour, dans deux
 * cliniques différentes, doivent laisser le temps de se déplacer (amendement de RG-05).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trajets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinique_a_id')->constrained('cliniques')->cascadeOnDelete();
            $table->foreignId('clinique_b_id')->constrained('cliniques')->cascadeOnDelete();
            $table->unsignedSmallInteger('duree_minutes');
            $table->timestampsTz();
            $table->unique(['clinique_a_id', 'clinique_b_id']);
        });

        // Paire rangée (a < b) : une seule ligne par couple de cliniques.
        DB::statement('ALTER TABLE trajets ADD CONSTRAINT trajets_paire_check CHECK (clinique_a_id < clinique_b_id)');
        DB::statement('ALTER TABLE trajets ADD CONSTRAINT trajets_duree_check
            CHECK (duree_minutes BETWEEN 60 AND 600 AND duree_minutes % 5 = 0)');

        // Plancher garanti par la base : jamais moins d'une heure entre deux cliniques différentes
        // le même jour. Le temps exact de chaque paire est vérifié par l'application.
        DB::statement('ALTER TABLE disponibilites ADD CONSTRAINT disponibilites_trajet_minimum EXCLUDE USING gist (
            praticien_id WITH =, jour_semaine WITH =, clinique_id WITH <>,
            int4range(debut_minutes, fin_minutes + 60) WITH &&)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE disponibilites DROP CONSTRAINT IF EXISTS disponibilites_trajet_minimum');
        Schema::dropIfExists('trajets');
    }
};
