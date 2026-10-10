<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Maintenances annoncées (SEC-09, spec SP5 R12). Le préavis de 48 h est garanti par PostgreSQL,
 * pas seulement par le formulaire : il se compte depuis l'annonce (`created_at`), en UTC.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenances', function (Blueprint $table) {
            $table->id();
            $table->timestampTz('debut');
            $table->timestampTz('fin');
            // Texte affiché dans le bandeau, jamais de donnée médicale ni de nom.
            $table->string('message', 200);
            $table->foreignId('annoncee_par_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('annulee_le')->nullable();
            $table->foreignId('annulee_par_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement("ALTER TABLE maintenances ADD CONSTRAINT maintenances_preavis_check
            CHECK (debut >= created_at + interval '48 hours')");
        DB::statement('ALTER TABLE maintenances ADD CONSTRAINT maintenances_periode_check CHECK (fin > debut)');
        // Une annulation a toujours une date et un auteur, et inversement.
        DB::statement('ALTER TABLE maintenances ADD CONSTRAINT maintenances_annulation_check
            CHECK ((annulee_le IS NULL) = (annulee_par_user_id IS NULL))');
        // Le bandeau lit la prochaine maintenance non annulée dont la fin est à venir.
        DB::statement('CREATE INDEX maintenances_annoncees_index ON maintenances (fin, debut) WHERE annulee_le IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenances');
    }
};
