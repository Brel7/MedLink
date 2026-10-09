<?php

namespace App\Http\Controllers\Activation;

use App\Activation\ActivationFailed;
use App\Activation\ActivationService;
use App\Audit\AuditResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Activation\VerifyCodeRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Étape 1 de l'activation : n° de dossier, date de naissance et code remis en clinique. */
class VerifyCodeController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('activation/verify');
    }

    public function store(VerifyCodeRequest $request, ActivationService $activation): RedirectResponse
    {
        $recordNumber = Patient::normalizeRecordNumber($request->string('record_number')->toString());

        try {
            $code = $activation->verify(
                $recordNumber,
                $request->string('birth_date')->toString(),
                $request->string('code')->toString(),
            );
        } catch (ActivationFailed $e) {
            audit()->record('activation.failed', null, AuditResult::Failed, [
                'record_number' => $recordNumber,
                'reason' => $e->reason,
            ]);

            return back()->withErrors(['code' => $e->getMessage()]);
        }

        $request->session()->put('activation', [
            'code_id' => $code->id,
            'verified_at' => now()->getTimestamp(),
        ]);

        return to_route('activation.account');
    }
}
