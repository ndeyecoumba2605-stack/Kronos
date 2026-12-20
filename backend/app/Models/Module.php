<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    protected $table = 'module';

    protected $fillable = [
        'intitule',
        'volume_cm',
        'volume_td',
        'volume_tp',
        'duree_seance',
        'semestre',
        'filiere_id'
    ];

    protected function casts(): array
    {
        return [
            'volume_cm' => 'integer',
            'volume_td' => 'integer',
            'volume_tp' => 'integer',
            'duree_seance' => 'integer',
            'filiere_id' => 'integer',
        ];
    }

    /**
     * Un module appartient à une filière.
     */
    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class, 'filiere_id');
    }
    public function groupes(): HasMany
    {
        return $this->hasMany(Groupe::class, 'module_id');
    }

    public function volumesGroupes(): HasMany
    {
        return $this->hasMany(ModuleGroupeVolume::class, 'module_id');
    }
}