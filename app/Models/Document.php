<?php

namespace App\Models;

use App\Enums\FormatDocument;
use App\Enums\TypeDocument;
use Carbon\CarbonImmutable;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Résultat ou document du dossier (PRA-06) : titre chiffré, fichier chiffré sur disque. Visible du
 * patient seulement une fois publié et tant qu'il n'est pas retiré (RG-06, RG-07).
 *
 * @property int $id
 * @property int $patient_id
 * @property int $praticien_id
 * @property TypeDocument $type
 * @property string $titre
 * @property FormatDocument $format
 * @property int $taille
 * @property string $empreinte
 * @property string $chemin
 * @property CarbonImmutable|null $publie_le
 * @property CarbonImmutable|null $retire_le
 * @property int|null $retire_par_user_id
 * @property-read Patient $patient
 * @property-read Praticien $praticien
 */
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    protected $fillable = [
        'patient_id', 'praticien_id', 'type', 'titre', 'format', 'taille', 'empreinte', 'chemin',
        'publie_le', 'retire_le', 'retire_par_user_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeDocument::class,
            'format' => FormatDocument::class,
            'titre' => 'encrypted',
            'taille' => 'integer',
            'publie_le' => 'immutable_datetime',
            'retire_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Praticien, $this> */
    public function praticien(): BelongsTo
    {
        return $this->belongsTo(Praticien::class);
    }

    /**
     * Documents visibles du patient : publiés et non retirés.
     *
     * @param  Builder<Document>  $query
     */
    public function scopePublies(Builder $query): void
    {
        $query->whereNotNull('publie_le')->whereNull('retire_le');
    }

    public function estPublie(): bool
    {
        return $this->publie_le !== null && $this->retire_le === null;
    }
}
