<?php

use App\Enums\Role;
use App\Models\AuditLog;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Route;
use PragmaRX\Google2FA\Google2FA;

/** DSI-01, spec SP5 R7 : les écritures du DSI exigent un code TOTP saisi depuis moins de 5 minutes, sans rejeu. */
const SECRET_DEMO = 'JBSWY3DPEHPK3PXP';

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->dsi = userWithRole(Role::Dsi, ['two_factor_secret' => encrypt(SECRET_DEMO)]);
    $this->code = fn () => app(Google2FA::class)->getCurrentOtp(SECRET_DEMO);

    // Une route protégée de test, comme le seront les écritures des tâches suivantes.
    Route::middleware(['web', 'auth', 'reauth.totp'])->get('/_test/action-sensible', fn () => 'ok')->name('test.sensible');
});

it('accepts a valid code for 5 minutes then asks again', function () {
    $this->actingAs($this->dsi)->get('/_test/action-sensible')->assertRedirect(route('dsi.reauth.show'));

    $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => ($this->code)()])
        ->assertRedirect('/_test/action-sensible');
    $this->actingAs($this->dsi)->get('/_test/action-sensible')->assertOk();

    $this->travel(6)->minutes();
    $this->actingAs($this->dsi)->get('/_test/action-sensible')->assertRedirect(route('dsi.reauth.show'));

    expect(AuditLog::where('action', 'reauth.succeeded')->count())->toBe(1);
});

it('shows the confirmation page to the DSI', function () {
    $this->actingAs($this->dsi)->get(route('dsi.reauth.show'))->assertOk();
});

it('refuses a replayed code', function () {
    $code = ($this->code)();
    $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => $code])->assertSessionHasNoErrors();

    $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => $code])->assertSessionHasErrors('code');
});

// Spec SP5 R7 : la fenêtre de tolérance accepte le code du pas suivant ; c'est ce pas qui doit être mémorisé.
it('refuses a replayed code of the next time step', function () {
    // Pas de temps figé : les deux essais tombent dans le même pas, quelle que soit la seconde du test.
    $google2fa = new class extends Google2FA
    {
        public int $pas = 0;

        public function getTimestamp()
        {
            return $this->pas;
        }
    };
    $google2fa->pas = intdiv(time(), 30);
    app()->instance(Google2FA::class, $google2fa);
    $code = $google2fa->oathTotp(SECRET_DEMO, $google2fa->pas + 1);

    $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => $code])->assertSessionHasNoErrors();

    $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => $code])->assertSessionHasErrors('code');
});

it('refuses a wrong or malformed code with a logged failure', function (mixed $code) {
    $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => $code])->assertSessionHasErrors('code');

    expect(AuditLog::where('action', 'reauth.failed')->where('result', 'denied')->count())->toBe(1);
    $this->actingAs($this->dsi)->get('/_test/action-sensible')->assertRedirect(route('dsi.reauth.show'));
})->with(['000000', '12345', 'abcdef', [['123456']]]);

it('limits attempts to 5 per minute', function () {
    foreach (range(1, 5) as $ignore) {
        $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => '000000'])->assertSessionHasErrors('code');
    }

    $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => ($this->code)()])->assertStatus(429);
});

it('never logs the code', function () {
    $code = ($this->code)();
    $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => '000000']);
    $this->actingAs($this->dsi)->post(route('dsi.reauth.store'), ['code' => $code]);

    expect(AuditLog::all()->pluck('context')->toJson())->not->toContain($code)->not->toContain('000000');
});

it('keeps the confirmation away from every other role', function (Role $role) {
    $this->actingAs(userWithRole($role))->get(route('dsi.reauth.show'))->assertForbidden();
})->with([Role::Administratif, Role::Praticien, Role::Patient]);
