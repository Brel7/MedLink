<?php

namespace App\Models;

use Database\Factories\SpecialiteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Spécialité médicale, avec la durée de consultation fixée par la Direction (CDC §3.4).
 *
 * @property int $id
 * @property string $libelle
 * @property int $duree_minutes
 * @property bool $active
 */
class Specialite extends Model
{
    /** @use HasFactory<SpecialiteFactory> */
    use HasFactory;

    protected $fillable = ['libelle', 'duree_minutes', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'duree_minutes' => 'integer'];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
