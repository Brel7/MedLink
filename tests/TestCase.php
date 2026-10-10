<?php

namespace Tests;

use App\Dossier\Antivirus;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Features;
use Tests\Support\FauxAntivirus;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Les tests ne dépendent pas des assets compilés (public/build).
        $this->withoutVite();

        // Ni du service clamd : seuls les tests du groupe clamav parlent au vrai antivirus.
        $this->app->instance(Antivirus::class, FauxAntivirus::sain());

        // Ni du disque privé de l'application : un test qui dépose un document n'y laisse aucun fichier.
        Storage::fake('local');
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
