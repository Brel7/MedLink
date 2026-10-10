<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Réglage d'une règle d'alerte (DSI-03). La logique de détection est dans le code (`App\Alertes`) ;
 * seuil, fenêtre et activation se modifient par le DSI, après ré-authentification, et sont journalisés.
 *
 * @property int $id
 * @property string $code
 * @property bool $active
 * @property int|null $seuil
 * @property int $fenetre_minutes
 * @property array<string, mixed> $parametres
 * @property int|null $updated_by_user_id
 * @property Carbon $updated_at
 */
class RegleAlerte extends Model
{
    public const RAFALE_DOSSIERS = 'rafale_dossiers';

    public const ECHECS_CONNEXION = 'echecs_connexion';

    public const CONNEXION_INHABITUELLE = 'connexion_inhabituelle';

    protected $table = 'regles_alerte';

    protected $fillable = ['code', 'active', 'seuil', 'fenetre_minutes', 'parametres', 'updated_by_user_id'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'seuil' => 'integer',
            'fenetre_minutes' => 'integer',
            'parametres' => 'array',
        ];
    }

    /** Libellé français d'un code de règle ; sert aussi au sujet des emails. */
    public static function libelleDuCode(string $code): string
    {
        return match ($code) {
            self::RAFALE_DOSSIERS => 'Consultations de dossiers en rafale',
            self::ECHECS_CONNEXION => 'Échecs de connexion répétés',
            self::CONNEXION_INHABITUELLE => 'Connexion inhabituelle',
            default => $code,
        };
    }

    public function libelle(): string
    {
        return self::libelleDuCode($this->code);
    }

    /** @return BelongsTo<User, $this> */
    public function modifieePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }
}
