<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Une sauvegarde chiffrée (SEC-11) : l'archive vit sur le disque local et sur le disque distant ;
 * cette ligne n'en garde que le nom, la taille, l'empreinte et l'historique des vérifications.
 *
 * @property int $id
 * @property string $fichier
 * @property int|null $taille
 * @property string|null $empreinte
 * @property CarbonImmutable $debut
 * @property CarbonImmutable|null $fin
 * @property string $statut reussie | echouee
 * @property string|null $erreur Motif court, jamais la sortie brute d'un outil
 * @property CarbonImmutable|null $copie_distante_verifiee_le
 * @property CarbonImmutable|null $restauration_testee_le
 * @property int|null $duree_restauration_s
 */
class Sauvegarde extends Model
{
    public const REUSSIE = 'reussie';

    public const ECHOUEE = 'echouee';

    protected $fillable = [
        'fichier', 'taille', 'empreinte', 'debut', 'fin', 'statut', 'erreur',
        'copie_distante_verifiee_le', 'restauration_testee_le', 'duree_restauration_s',
    ];

    protected function casts(): array
    {
        return [
            'taille' => 'integer',
            'debut' => 'immutable_datetime',
            'fin' => 'immutable_datetime',
            'copie_distante_verifiee_le' => 'immutable_datetime',
            'restauration_testee_le' => 'immutable_datetime',
            'duree_restauration_s' => 'integer',
        ];
    }
}
