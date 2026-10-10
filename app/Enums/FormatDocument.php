<?php

namespace App\Enums;

/** Formats acceptés (PRA-06), reconnus par la signature du contenu, jamais par l'extension. */
enum FormatDocument: string
{
    case Pdf = 'pdf';
    case Jpeg = 'jpeg';
    case Png = 'png';

    public function extension(): string
    {
        return match ($this) {
            self::Pdf => 'pdf',
            self::Jpeg => 'jpg',
            self::Png => 'png',
        };
    }

    public function mime(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Jpeg => 'image/jpeg',
            self::Png => 'image/png',
        };
    }
}
