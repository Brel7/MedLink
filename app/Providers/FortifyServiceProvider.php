<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Audit\AuditResult;
use App\Auth\LoginAttemptGuard;
use App\Enums\UserStatus;
use App\Http\Responses\NeutralPasswordResetLinkResponse;
use App\Http\Responses\RoleAwareLoginResponse;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, NeutralPasswordResetLinkResponse::class);
        $this->app->singleton(SuccessfulPasswordResetLinkRequestResponse::class, NeutralPasswordResetLinkResponse::class);
        $this->app->singleton(LoginResponse::class, RoleAwareLoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, RoleAwareLoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::authenticateUsing($this->authenticate(...));
    }

    /**
     * Connexion MedLink (PAT-02, PRA-01, ADM-01) : message générique, verrouillage par compte,
     * comptes désactivés refusés, « se souvenir de moi » ignoré, échecs journalisés.
     */
    private function authenticate(Request $request): ?User
    {
        $email = strtolower(trim((string) $request->input('email')));
        $password = (string) $request->input('password');

        // Pas de cookie de connexion longue durée : la session doit pouvoir expirer (SEC-05).
        $request->merge(['remember' => false]);

        $user = User::where('email', $email)->first();

        if ($user === null) {
            Hash::check($password, $this->dummyHash()); // temps de réponse comparable
            audit()->record('auth.login_failed', null, AuditResult::Failed, ['email' => $email, 'reason' => 'unknown_user']);

            return null;
        }

        $attempts = app(LoginAttemptGuard::class);
        $attempts->ensureNotLocked($user);

        if (! Hash::check($password, $user->password)) {
            audit()->record('auth.login_failed', $user, AuditResult::Failed, ['reason' => 'wrong_password']);
            $attempts->registerFailure($user);

            return null;
        }

        if ($user->status === UserStatus::Disabled) {
            audit()->record('auth.login_failed', $user, AuditResult::Failed, ['reason' => 'disabled']);

            return null;
        }

        return $user;
    }

    private function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // Limiteur par IP, tous comptes confondus ; le verrouillage par compte est géré par LoginAttemptGuard.
        // Même message que le verrouillage, pour ne rien révéler sur l'existence du compte.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(config('medlink.lockout.ip_per_minute'))
                ->by('login|'.$request->ip())
                ->response(fn () => back()->withInput($request->only('email'))->withErrors(['email' => __('auth.locked')]));
        });

        // Activation : 5 essais par 15 minutes, par IP et par n° de dossier.
        RateLimiter::for('activation', function (Request $request) {
            $record = Str::upper(trim((string) $request->input('record_number')));

            return Limit::perMinutes(15, config('medlink.activation.throttle_per_15min'))
                ->by($request->ip().'|'.$record);
        });
    }
}
