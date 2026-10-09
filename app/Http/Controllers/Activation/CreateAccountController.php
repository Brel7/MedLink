<?php

namespace App\Http\Controllers\Activation;

use App\Activation\ActivationFailed;
use App\Activation\ActivationService;
use App\Audit\AuditResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Activation\CreateAccountRequest;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Étape 2 de l'activation : identifiants et consentement (PAT-01). */
class CreateAccountController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        if ($this->verifiedCodeId($request) === null) {
            return to_route('activation.show');
        }

        return Inertia::render('activation/create-account', [
            'consentVersion' => config('medlink.consent_version'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(CreateAccountRequest $request, ActivationService $activation): RedirectResponse
    {
        $codeId = $this->verifiedCodeId($request);

        if ($codeId === null) {
            return to_route('activation.show');
        }

        try {
            $user = $activation->complete(
                $codeId,
                $request->string('email')->toString(),
                $request->string('password')->toString(),
            );
        } catch (ActivationFailed $e) {
            $request->session()->forget('activation');
            audit()->record('activation.failed', null, AuditResult::Failed, ['reason' => $e->reason]);

            return to_route('activation.show')->withErrors(['code' => $e->getMessage()]);
        }

        $request->session()->forget('activation');

        Auth::login($user);
        $request->session()->regenerate();

        event(new Registered($user));

        return to_route('verification.notice');
    }

    /** Code validé à l'étape 1, s'il l'a été il y a moins de 15 minutes. */
    private function verifiedCodeId(Request $request): ?int
    {
        /** @var array{code_id?: int, verified_at?: int}|null $state */
        $state = $request->session()->get('activation');
        $ttl = config('medlink.activation.verified_ttl_minutes') * 60;

        if (! isset($state['code_id'], $state['verified_at']) || now()->getTimestamp() - $state['verified_at'] > $ttl) {
            return null;
        }

        return $state['code_id'];
    }
}
