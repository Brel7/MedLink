<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADM-04, RG-09 : un code d'activation n'est émis qu'après contrôle de l'identité sur pièce ; on garde
 * la date et l'auteur du contrôle, jamais le numéro de la pièce. Les numéros de dossier viennent d'une séquence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->timestampTz('identite_controlee_le')->nullable();
            $table->foreignId('identite_controlee_par_user_id')->nullable()->constrained('users')->restrictOnDelete();
        });

        // Rattachée à la colonne : supprimée avec la table (migrate:fresh), jamais orpheline.
        DB::statement('CREATE SEQUENCE IF NOT EXISTS patients_record_seq START WITH 101 MINVALUE 1 OWNED BY patients.record_number');
    }

    public function down(): void
    {
        DB::statement('DROP SEQUENCE IF EXISTS patients_record_seq');

        Schema::table('patients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('identite_controlee_par_user_id');
            $table->dropColumn('identite_controlee_le');
        });
    }
};
