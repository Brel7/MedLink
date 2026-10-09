<?php

namespace App\Activation;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\ActivationCode;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Activation d'un compte patient à partir d'un dossier vérifié en clinique (PAT-01, RG-09).
 */
class ActivationService
{
    /**
     * Vérifie le triplet n° de dossier / date de naissance / code et renvoie le code validé.
     *
     * @throws ActivationFailed
     */
    public function verify(string $recordNumber, string $birthDate, string $code): ActivationCode
    {
        $patient = Patient::where('record_number', Patient::normalizeRecordNumber($recordNumber))->first();

        if ($patient === null) {
            throw new ActivationFailed('unknown_record');
        }

        if ($patient->isActivated()) {
            throw new ActivationFailed('already_activated');
        }

        $activationCode = $patient->activationCodes()->whereNull('used_at')->latest('id')->first();

        if ($activationCode === null || ! $activationCode->isUsable()) {
            throw new ActivationFailed('no_usable_code');
        }

        // Toute erreur sur un dossier qui a un code valide consomme une tentative :
        // au bout de 5, le code est inutilisable (protection contre la force brute).
        if ($this->normalizeDate($birthDate) !== $patient->birth_date) {
            $activationCode->increment('attempts');

            throw new ActivationFailed('wrong_birth_date');
        }

        if (! Hash::check(ActivationCodeIssuer::normalize($code), $activationCode->code_hash)) {
            $activationCode->increment('attempts');

            throw new ActivationFailed('wrong_code');
        }

        return $activationCode;
    }

    /**
     * Crée le compte patient (statut « pending » jusqu'à la vérification de l'email).
     *
     * @throws ActivationFailed si le code a été utilisé, a expiré ou a été épuisé entre-temps
     */
    public function complete(int $activationCodeId, string $email, string $password): User
    {
        return DB::transaction(function () use ($activationCodeId, $email, $password) {
            $activationCode = ActivationCode::whereKey($activationCodeId)->lockForUpdate()->first();
            $patient = $activationCode?->patient()->lockForUpdate()->first();

            if ($activationCode === null || $patient === null || ! $activationCode->isUsable() || $patient->isActivated()) {
                throw new ActivationFailed('code_no_longer_usable');
            }

            $user = User::create([
                'name' => $patient->first_name.' '.$patient->last_name,
                'email' => $email,
                'password' => $password,
                'status' => UserStatus::Pending,
            ]);
            $user->assignRole(Role::Patient->value);

            $patient->update([
                'user_id' => $user->id,
                'consent_at' => now(),
                'consent_version' => config('medlink.consent_version'),
            ]);
            $activationCode->update(['used_at' => now()]);

            audit()->record('activation.completed', $user, context: ['record_number' => $patient->record_number]);

            return $user;
        });
    }

    /** Date stricte au format Y-m-d (refuse 2024-02-31, « abc », 14/05/1990…). */
    private function normalizeDate(string $date): ?string
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', trim($date));
        } catch (InvalidFormatException) {
            return null;
        }

        return $parsed !== null && $parsed->format('Y-m-d') === trim($date) ? $parsed->format('Y-m-d') : null;
    }
}
