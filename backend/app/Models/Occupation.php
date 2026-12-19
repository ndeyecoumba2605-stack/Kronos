<?php

namespace App\Models;

use App\Support\Api\CalendrierScolaire;
use App\Support\Api\ProgrammeModules;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Occupation extends Model
{
    /** Toute séance créée ou déplacée doit tomber un jour ouvré de l'année scolaire. */
    protected static function booted(): void
    {
        static::saving(function (Occupation $o): void {
            // Un lien unique par séance en ligne, retiré au retour en présentiel.
            if ($o->type === 'SEANCE') {
                if ($o->en_ligne && ! $o->lien_visio) {
                    $o->lien_visio = rtrim(config('services.jitsi.url'), '/').'/Kronos'.Str::random(20);
                } elseif (! $o->en_ligne) {
                    $o->lien_visio = null;
                }
            }
            if ($o->type === 'SEANCE' && $o->statut !== 'ANNULEE' && ($o->isDirty('module_id') || $o->isDirty('promotion_id'))) {
                ProgrammeModules::verifier((int) $o->module_id, (int) $o->promotion_id);
            }
            if ($o->type === 'SEANCE' && $o->statut !== 'ANNULEE' && $o->isDirty('debut')) {
                CalendrierScolaire::pour((int) $o->promotion_id)->verifier(Carbon::parse($o->debut));
            }
        });
    }

    protected $table = 'occupation';

    protected $fillable = [
        'type',
        'debut',
        'fin',
        'statut',
        'type_seance',
        'en_ligne',
        'lien_visio',
        'module_id',
        'promotion_id',
        'edt_id',
        'enseignant_id',
        'serie_id',
        'motif',
        'effectif',
        'demandeur_id',
        'valide_par_id',
        'salle_id',
    ];

    protected function casts(): array
    {
        return [
             'debut' => 'datetime',
            'fin' => 'datetime',
            'en_ligne' => 'boolean',
            'module_id' => 'integer',
            'promotion_id' => 'integer',
            'edt_id' => 'integer',
            'enseignant_id' => 'integer',
            'serie_id' => 'integer',
            'effectif' => 'integer',
            'demandeur_id' => 'integer',
            'valide_par_id' => 'integer',
            'salle_id' => 'integer',
        ];
    }

    public function emploiDuTemps(): BelongsTo
    {
        return $this->belongsTo(EmploiDuTemps::class, 'edt_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }

    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }

    public function salle(): BelongsTo
    {
        return $this->belongsTo(Salle::class, 'salle_id');
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(SerieSeance::class, 'serie_id');
    }

    public function groupes()
    {
        return $this->belongsToMany(
            Groupe::class,
            'seance_groupe',
            'occupation_id',
            'groupe_id'
        );
    }

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandeur_id');
    }

    /**
     * Utilisateur ayant validé la réservation.
     */
    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par_id');
    }

}