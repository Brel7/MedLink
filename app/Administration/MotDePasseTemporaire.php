<?php

namespace App\Administration;

/**
 * Mot de passe temporaire d'un compte (ADM-02, spec SP5 R5) : remis en main propre, il ne contient aucun
 * caractère ambigu (0/O, 1/l/I) et respecte la politique de mots de passe (majuscule, minuscule, chiffre, symbole).
 */
final class MotDePasseTemporaire
{
    private const MAJUSCULES = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const MINUSCULES = 'abcdefghijkmnpqrstuvwxyz';

    private const CHIFFRES = '23456789';

    private const SYMBOLES = '!@#%*?-+=';

    public static function generer(): string
    {
        $longueur = (int) config('medlink.administration.mot_de_passe_temporaire');
        $tous = self::MAJUSCULES.self::MINUSCULES.self::CHIFFRES.self::SYMBOLES;

        // Un caractère de chaque classe, le reste au hasard dans l'ensemble, puis mélange cryptographique.
        $caracteres = [
            self::tirer(self::MAJUSCULES),
            self::tirer(self::MINUSCULES),
            self::tirer(self::CHIFFRES),
            self::tirer(self::SYMBOLES),
        ];
        while (count($caracteres) < $longueur) {
            $caracteres[] = self::tirer($tous);
        }

        for ($i = count($caracteres) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$caracteres[$i], $caracteres[$j]] = [$caracteres[$j], $caracteres[$i]];
        }

        return implode('', $caracteres);
    }

    private static function tirer(string $alphabet): string
    {
        return $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
}
