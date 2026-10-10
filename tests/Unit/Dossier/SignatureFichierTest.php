<?php

use App\Dossier\SignatureFichier;
use App\Enums\FormatDocument;

/** R4 : le format vient des premiers octets du contenu, jamais de l'extension ni du type annoncé. */
it('recognises the accepted formats by their signature', function (string $debut, FormatDocument $format) {
    expect(SignatureFichier::detecter($debut.'suite du fichier'))->toBe($format);
})->with([
    'pdf' => ["%PDF-1.7\n", FormatDocument::Pdf],
    'jpeg' => ["\xFF\xD8\xFF\xE0", FormatDocument::Jpeg],
    'png' => ["\x89PNG\r\n\x1A\n", FormatDocument::Png],
]);

it('rejects an executable even when it is named like a PDF', function () {
    expect(SignatureFichier::detecter("MZ\x90\x00 programme.pdf"))->toBeNull();
});

it('rejects empty or truncated content', function (string $contenu) {
    expect(SignatureFichier::detecter($contenu))->toBeNull();
})->with(['vide' => [''], 'png tronqué' => ["\x89PNG"], 'pdf sans tiret' => ['%PDF']]);
