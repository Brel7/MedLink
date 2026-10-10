<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rendez-vous (PAT-05) : seule ligne stockée, les créneaux restent calculés. RG-01 est garanti par
 * PostgreSQL : ni le praticien ni le patient n'ont deux rendez-vous confirmés qui se chevauchent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rendez_vous', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('praticien_id')->constrained('praticiens')->restrictOnDelete();
            // Clés simples : une clé composite vers clinique_praticien empêcherait à jamais de retirer
            // une clinique à un praticien qui y a eu un rendez-vous. Le rattachement est vérifié à la réservation.
            $table->foreignId('clinique_id')->constrained('cliniques')->restrictOnDelete();
            $table->timestampTz('debut');
            $table->timestampTz('fin');
            $table->text('motif')->nullable();
            $table->string('statut', 20)->default('confirme');
            $table->string('annule_par', 20)->nullable();
            $table->timestampTz('annule_le')->nullable();
            $table->foreignId('reserve_par_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('remplace_id')->nullable()->constrained('rendez_vous')->restrictOnDelete();
            $table->timestampTz('rappel_envoye_le')->nullable();
            $table->timestampsTz();

            $table->index(['patient_id', 'debut']);
            $table->index(['praticien_id', 'debut']);
        });

        DB::statement('ALTER TABLE rendez_vous ADD CONSTRAINT rendez_vous_periode_check CHECK (debut < fin)');
        DB::statement("ALTER TABLE rendez_vous ADD CONSTRAINT rendez_vous_statut_check CHECK (statut IN ('confirme', 'annule', 'non_honore'))");
        DB::statement("ALTER TABLE rendez_vous ADD CONSTRAINT rendez_vous_annule_par_check CHECK (annule_par IN ('patient', 'praticien', 'administratif'))");
        DB::statement("ALTER TABLE rendez_vous ADD CONSTRAINT rendez_vous_annulation_check CHECK (
            (statut = 'annule') = (annule_par IS NOT NULL AND annule_le IS NOT NULL)
            AND (statut = 'annule' OR (annule_par IS NULL AND annule_le IS NULL)))");
        DB::statement("ALTER TABLE rendez_vous ADD CONSTRAINT rendez_vous_praticien_no_overlap EXCLUDE USING gist (
            praticien_id WITH =, tstzrange(debut, fin) WITH &&) WHERE (statut = 'confirme')");
        DB::statement("ALTER TABLE rendez_vous ADD CONSTRAINT rendez_vous_patient_no_overlap EXCLUDE USING gist (
            patient_id WITH =, tstzrange(debut, fin) WITH &&) WHERE (statut = 'confirme')");
        DB::statement("CREATE INDEX rendez_vous_rappels_index ON rendez_vous (debut)
            WHERE statut = 'confirme' AND rappel_envoye_le IS NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('rendez_vous');
    }
};
