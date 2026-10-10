<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Index de recherche du journal d'audit (DSI-02, DSI-03) : consultations d'un dossier (`context->>'patient_id'`)
 * et activité d'un compte sur une période. La requête doit employer exactement la même expression.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("create index audit_logs_patient_id_index on audit_logs ((context->>'patient_id'))");
        DB::statement('create index audit_logs_user_id_created_at_index on audit_logs (user_id, created_at)');
    }

    public function down(): void
    {
        DB::statement('drop index if exists audit_logs_user_id_created_at_index');
        DB::statement('drop index if exists audit_logs_patient_id_index');
    }
};
