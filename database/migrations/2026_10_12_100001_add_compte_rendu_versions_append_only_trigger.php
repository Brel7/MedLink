<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RG-10 : une version de compte-rendu n'est jamais modifiée ni supprimée. Modifier un compte-rendu,
 * c'est ajouter une version ; PostgreSQL refuse le reste, même en SQL direct.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION compte_rendu_versions_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'compte_rendu_versions is append-only';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER compte_rendu_versions_no_update_delete
                BEFORE UPDATE OR DELETE ON compte_rendu_versions
                FOR EACH ROW EXECUTE FUNCTION compte_rendu_versions_append_only();

            CREATE TRIGGER compte_rendu_versions_no_truncate
                BEFORE TRUNCATE ON compte_rendu_versions
                FOR EACH STATEMENT EXECUTE FUNCTION compte_rendu_versions_append_only();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS compte_rendu_versions_no_truncate ON compte_rendu_versions;
            DROP TRIGGER IF EXISTS compte_rendu_versions_no_update_delete ON compte_rendu_versions;
            DROP FUNCTION IF EXISTS compte_rendu_versions_append_only();
            SQL);
    }
};
