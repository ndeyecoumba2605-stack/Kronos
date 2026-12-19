<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmploiDuTemps extends Model
{
    protected $table = 'emploi_du_temps';

    protected $fillable = [
        'semestre',
        'semaine_debut',
        'statut',
        'version',
        'date_publication',
        'filiere_id',
        'promotion_id',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'date_publication' => 'date',
            'semaine_debut' => 'date:Y-m-d',
            'filiere_id' => 'integer',
        ];
    }

    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class, 'filiere_id');
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }

    public function seances(): HasMany
    {
        return $this->hasMany(Occupation::class, 'edt_id')
            ->where('type', 'SEANCE');
    }
}