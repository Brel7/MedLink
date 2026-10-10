<?php

namespace App\Activation;

use App\Models\Patient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;

/**
 * Émet le code d'activation remis en clinique (RG-09, ADM-04). Le code n'est stocké que haché
 * et n'est affiché qu'une fois ; émettre un nouveau code invalide les précédents.
 */
class ActivationCodeIssuer
{
    /** Alphabet sans caractères ambigus (0/O, 1/I/L). */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const LENGTH = 10;

    /** Retourne le code en clair au format XXXXX-XXXXX. */
    public function issue(Patient $patient): string
    {
        // RG-09 : pas de code sans contrôle de l'identité sur pièce, en clinique.
        if ($patient->identite_controlee_le === null) {
            throw new LogicException("L'identité du dossier {$patient->record_number} n'a pas été contrôlée sur pièce.");
        }

        $code = $this->generate();

        DB::transaction(function () use ($patient, $code) {
            $patient->activationCodes()
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            $patient->activationCodes()->create([
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addDays(config('medlink.activation.code_ttl_days')),
            ]);
        });

        audit()->record('activation.code_issued', $patient, context: [
            'record_number' => $patient->record_number,
        ]);

        return substr($code, 0, 5).'-'.substr($code, 5);
    }

    /** Forme canonique d'un code saisi : majuscules, sans tiret ni espace. */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', $code));
    }

    private function generate(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }
}
