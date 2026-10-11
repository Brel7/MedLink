<?php

namespace Tests\Support;

use App\Dossier\Antivirus;
use App\Dossier\AntivirusIndisponible;

/** Double de test de l'antivirus : réponse fixée, contenus analysés enregistrés. */
class FauxAntivirus implements Antivirus
{
    /** @var list<string> */
    private array $analyses = [];

    private function __construct(private readonly string $mode, private readonly ?string $signature = null) {}

    public static function sain(): self
    {
        return new self('sain');
    }

    public static function infecte(string $signature = 'Eicar-Test-Signature'): self
    {
        return new self('infecte', $signature);
    }

    public static function indisponible(): self
    {
        return new self('indisponible');
    }

    public function analyser(string $contenu): ?string
    {
        $this->analyses[] = $contenu;

        return match ($this->mode) {
            'infecte' => $this->signature,
            'indisponible' => throw new AntivirusIndisponible('faux antivirus indisponible'),
            default => null,
        };
    }

    public function disponible(): bool
    {
        return $this->mode !== 'indisponible';
    }

    /** @return list<string> */
    public function analyses(): array
    {
        return $this->analyses;
    }
}
