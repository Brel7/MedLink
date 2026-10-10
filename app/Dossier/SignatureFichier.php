<?php

namespace App\Dossier;

use App\Enums\FormatDocument;

/** R4 : le format d'un fichier se lit dans ses premiers octets ; l'extension et le type annoncé sont ignorés. */
class SignatureFichier
{
    private const SIGNATURES = [
        '%PDF-' => FormatDocument::Pdf,
        "\xFF\xD8\xFF" => FormatDocument::Jpeg,
        "\x89PNG\r\n\x1A\n" => FormatDocument::Png,
    ];

    public static function detecter(string $contenu): ?FormatDocument
    {
        foreach (self::SIGNATURES as $signature => $format) {
            if (str_starts_with($contenu, $signature)) {
                return $format;
            }
        }

        return null;
    }
}
