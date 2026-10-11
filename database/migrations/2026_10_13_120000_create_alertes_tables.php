<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alertes de sécurité (DSI-03) : les règles sont dans le code, leurs seuils en base (modifiables par le DSI) ;
 * une alerte n'est relevée qu'une fois par règle, cible et fenêtre (contrainte d'unicité).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regles_alerte', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('seuil')->nullable();
            $table->unsignedInteger('fenetre_minutes');
            $table->jsonb('parametres')->default('{}');
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('alertes', function (Blueprint $table) {
            $table->id();
            $table->string('regle_code', 40);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('cible', 100);
            $table->timestampTz('fenetre_debut');
            $table->jsonb('details')->default('{}');
            $table->timestampTz('detectee_le');
            $table->timestampTz('traitee_le')->nullable();
            $table->foreignId('traitee_par_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('note', 500)->nullable();

            $table->unique(['regle_code', 'cible', 'fenetre_debut']);
            $table->index('detectee_le');
            $table->index('traitee_le');
        });

        $config = config('medlink.alertes');
        $maintenant = now()->utc()->toDateTimeString();

        $regles = [
            [
                'code' => 'rafale_dossiers',
                'seuil' => $config['rafale_dossiers']['seuil'],
                'fenetre_minutes' => $config['rafale_dossiers']['fenetre_minutes'],
                'parametres' => '{}',
            ],
            [
                'code' => 'echecs_connexion',
                'seuil' => $config['echecs_connexion']['seuil'],
                'fenetre_minutes' => $config['echecs_connexion']['fenetre_minutes'],
                'parametres' => '{}',
            ],
            [
                // Pas de seuil : la règle juge chaque connexion. La « fenêtre » est la période relue à chaque analyse.
                'code' => 'connexion_inhabituelle',
                'seuil' => null,
                'fenetre_minutes' => 60,
                'parametres' => json_encode([
                    'debut' => $config['connexion_inhabituelle']['debut'],
                    'fin' => $config['connexion_inhabituelle']['fin'],
                    'historique_jours' => $config['connexion_inhabituelle']['historique_jours'],
                ], JSON_THROW_ON_ERROR),
            ],
        ];

        DB::table('regles_alerte')->insert(array_map(
            fn (array $ligne) => $ligne + ['active' => true, 'created_at' => $maintenant, 'updated_at' => $maintenant],
            $regles,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('alertes');
        Schema::dropIfExists('regles_alerte');
    }
};
