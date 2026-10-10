<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Dernier état connu d'un contrôle de supervision (SEC-09) : il sert à n'alerter les DSI qu'au
 * changement d'état (OK → KO, KO → OK), et non à chaque passage.
 *
 * @property int $id
 * @property string $code
 * @property string $statut ok | ko
 * @property string|null $message
 * @property CarbonImmutable $depuis
 * @property CarbonImmutable $verifie_le
 */
class ControleSysteme extends Model
{
    public $timestamps = false;

    protected $table = 'controles_systeme';

    protected $fillable = ['code', 'statut', 'message', 'depuis', 'verifie_le'];

    protected function casts(): array
    {
        return [
            'depuis' => 'immutable_datetime',
            'verifie_le' => 'immutable_datetime',
        ];
    }
}
