<?php

namespace App\Providers;

use App\Dossier\Antivirus;
use App\Dossier\ClamAvAntivirus;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Antivirus des documents (PRA-06) : clamd sur le réseau interne Docker.
        $this->app->bind(Antivirus::class, fn () => new ClamAvAntivirus(
            (string) config('medlink.dossier.clamav.hote'),
            (int) config('medlink.dossier.clamav.port'),
            (int) config('medlink.dossier.clamav.delai_secondes'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiters();
        $this->configureRouteParameters();
    }

    /**
     * Tout identifiant de route est un entier : une valeur hors format répond 404 sans requête en base.
     * Contraintes globales, appliquées à toute route déclarée ensuite (RouteGuardTest le vérifie).
     */
    protected function configureRouteParameters(): void
    {
        Route::patterns(array_fill_keys([
            'id', 'user', 'patient', 'praticien', 'clinique', 'specialite', 'fermeture', 'trajet',
            'disponibilite', 'absence', 'rendezVous', 'document', 'compteRendu', 'alerte', 'regle', 'maintenance',
        ], '[0-9]{1,18}'));
    }

    /** Limiteurs des rendez-vous : écritures (anti-abus de réservation) et recherche de créneaux. */
    protected function configureRateLimiters(): void
    {
        RateLimiter::for('rendez-vous', fn (Request $request) => Limit::perMinute(10)->by('rendez-vous|'.($request->user()->id ?? $request->ip())));
        // Dossier médical : écritures de comptes-rendus, publication et retrait de documents.
        RateLimiter::for('dossier', fn (Request $request) => Limit::perMinute(20)->by('dossier|'.($request->user()->id ?? $request->ip())));
        RateLimiter::for('creneaux', fn (Request $request) => Limit::perMinute(60)->by('creneaux|'.($request->user()->id ?? $request->ip())));
        // Documents : chaque dépôt passe par l'antivirus ; les téléchargements déchiffrent des fichiers.
        RateLimiter::for('documents', fn (Request $request) => Limit::perMinute(10)->by('documents|'.($request->user()->id ?? $request->ip())));
        RateLimiter::for('telechargements', fn (Request $request) => Limit::perMinute(30)->by('telechargements|'.($request->user()->id ?? $request->ip())));
        // Back-office : écritures de l'administratif et du DSI, codes de ré-authentification, exports.
        RateLimiter::for('administration', fn (Request $request) => Limit::perMinute(20)->by('administration|'.($request->user()->id ?? $request->ip())));
        RateLimiter::for('reauth', fn (Request $request) => Limit::perMinute(5)->by('reauth|'.($request->user()->id ?? $request->ip())));
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(5)->by('exports|'.($request->user()->id ?? $request->ip())));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Derrière un proxy qui termine le TLS (tunnel de démo, futur hébergement) : générer des liens https.
        // Inerte tant que FORCE_HTTPS n'est pas défini, donc sans effet en développement ni en recette.
        if (config('trustedproxy.force_https')) {
            URL::forceScheme('https');
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Politique MedLink (CDC §6.1) appliquée dans tous les environnements. Le contrôle des mots de
        // passe compromis n'envoie qu'un préfixe de hash (k-anonymat) ; il est désactivé dans les tests.
        Password::defaults(function (): Password {
            $rule = Password::min(12)->mixedCase()->letters()->numbers()->symbols();

            return config('medlink.password_uncompromised_check') ? $rule->uncompromised() : $rule;
        });
    }
}
