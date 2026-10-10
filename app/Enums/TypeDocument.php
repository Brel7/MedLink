<?php

namespace App\Enums;

enum TypeDocument: string
{
    case Resultat = 'resultat';
    case Document = 'document';

    public function label(): string
    {
        return match ($this) {
            self::Resultat => 'Résultat d’examen',
            self::Document => 'Document',
        };
    }
}
