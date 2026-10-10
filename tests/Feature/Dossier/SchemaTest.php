<?php

use App\Models\CompteRendu;
use App\Models\Document;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Garanties tenues par PostgreSQL lui-même (RG-10, RG-07, SEC-02) : écritures en SQL brut. */
function erreurSql(callable $instruction): ?string
{
    try {
        DB::transaction(fn () => $instruction());
    } catch (QueryException $e) {
        return $e->getCode().' '.$e->getMessage();
    }

    return null;
}

it('stores report content and document titles encrypted', function () {
    $compteRendu = CompteRendu::factory()->create();
    $document = Document::factory()->create(['titre' => 'Bilan sanguin']);

    $contenuBrut = DB::table('compte_rendu_versions')->where('compte_rendu_id', $compteRendu->id)->value('contenu');
    $titreBrut = DB::table('documents')->where('id', $document->id)->value('titre');

    expect($contenuBrut)->not->toBe($compteRendu->derniereVersion->contenu)
        ->and($compteRendu->fresh()->derniereVersion->contenu)->toBeString()->not->toBeEmpty()
        ->and($titreBrut)->not->toContain('Bilan')
        ->and($document->fresh()->titre)->toBe('Bilan sanguin');
});

it('refuses to update or delete a report version, even in SQL', function () {
    $compteRendu = CompteRendu::factory()->create();

    expect(erreurSql(fn () => DB::update('update compte_rendu_versions set contenu = ? where compte_rendu_id = ?', ['falsifié', $compteRendu->id])))
        ->toContain('append-only')
        ->and(erreurSql(fn () => DB::delete('delete from compte_rendu_versions where compte_rendu_id = ?', [$compteRendu->id])))
        ->toContain('append-only')
        ->and(DB::table('compte_rendu_versions')->where('compte_rendu_id', $compteRendu->id)->count())->toBe(1);
});

it('refuses two versions with the same number', function () {
    $compteRendu = CompteRendu::factory()->create();

    expect(erreurSql(fn () => DB::table('compte_rendu_versions')->insert([
        'compte_rendu_id' => $compteRendu->id, 'numero' => 1, 'contenu' => 'x', 'created_at' => now(),
    ])))->toStartWith('23505');
});

it('requires the withdrawer when a document is withdrawn', function () {
    $document = Document::factory()->create();

    expect(erreurSql(fn () => DB::table('documents')->where('id', $document->id)->update(['retire_le' => now()])))
        ->toStartWith('23514');
});

it('rejects an unknown document type or format', function (string $colonne, string $valeur) {
    $document = Document::factory()->create();

    expect(erreurSql(fn () => DB::table('documents')->where('id', $document->id)->update([$colonne => $valeur])))
        ->toStartWith('23514');
})->with([
    'type' => ['type', 'ordonnance'],
    'format' => ['format', 'exe'],
]);
