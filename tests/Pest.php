<?php

use App\Enums\Role;
use App\Models\Clinique;
use App\Models\Praticien;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/** Utilisateur portant un rôle ; le personnel a déjà enrôlé sa MFA (la MFA forcée est testée à part). */
function userWithRole(Role $role, array $attributes = []): User
{
    $user = User::factory()->create([
        'two_factor_confirmed_at' => $role->requiresMfa() ? now() : null,
        ...$attributes,
    ]);
    $user->assignRole($role->value);

    return $user;
}

/**
 * Compte praticien avec sa fiche et ses rattachements ; crée les cliniques et la spécialité manquantes.
 *
 * @param  list<string>  $cliniques
 */
function praticienWithFiche(array $cliniques = ['Tunis'], string $specialite = 'Médecine générale', int $duree = 20): User
{
    $user = userWithRole(Role::Praticien);
    $fiche = Praticien::create([
        'user_id' => $user->id,
        'specialite_id' => Specialite::firstOrCreate(['libelle' => $specialite], ['duree_minutes' => $duree])->id,
    ]);

    $fiche->cliniques()->attach(collect($cliniques)->map(fn (string $nom) => Clinique::firstOrCreate(
        ['nom' => $nom],
        ['ville' => $nom, 'couleur' => '#1F6F8B'],
    )->id)->all());

    return $user->refresh();
}
