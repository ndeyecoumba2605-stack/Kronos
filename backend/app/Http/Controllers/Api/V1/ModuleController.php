<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Support\Api\GroupVolumeAccounting;
use App\Support\Api\ModulePayload;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModuleController extends Controller
{
    /**
     * Modifier un module.
     *
     * PATCH /modules/{id}
     *
     * ADMINISTRATEUR
     * RESPONSABLE (ses filières)
     */
    public function update(Request $request, int $id)
    {
        $module = Module::with('filiere')->find($id);

        if (! $module) {
            return response()->json([
                'message' => 'Module introuvable.',
            ], 404);
        }

        $user = $request->user();

        // Vérification des autorisations.
        $estAutorise = $user->role === 'ADMINISTRATEUR';

        if ($user->role === 'RESPONSABLE') {
            $estAutorise =
                $module->filiere &&
                $module->filiere->responsable_id == $user->id;
        }

        if (! $estAutorise) {
            return response()->json([
                'message' => 'Vous n\'êtes pas autorisé à modifier ce module.',
            ], 403);
        }

        // Validation des données.
        $validated = $request->validate([
            'semestre' => ['sometimes', 'nullable', 'in:S1,S2,S3,S4,S5,S6'],
            'intitule' => [
                'sometimes',
                'required',
                'string',
                'max:200',
            ],

            'volume_cm' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],

            'volume_td' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],

            'volume_tp' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],

            'duree_seance' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
            ],
        ]);

        [$module, $estPlanifie] = DB::transaction(function () use ($module, $validated) {
            $module = Module::whereKey($module->id)->lockForUpdate()->firstOrFail();
            $volumesFinals = [
                'volume_cm' => $validated['volume_cm'] ?? $module->volume_cm,
                'volume_td' => $validated['volume_td'] ?? $module->volume_td,
                'volume_tp' => $validated['volume_tp'] ?? $module->volume_tp,
            ];
            if (array_sum($volumesFinals) <= 0) {
                throw ValidationException::withMessages([
                    'volume_cm' => ['La somme des volumes horaires doit être supérieure à zéro.'],
                ]);
            }

            $volumesGroupes = DB::table('module_groupe_volume as v')
                ->join('groupe as g', 'g.id', '=', 'v.groupe_id')
                ->where('v.module_id', $module->id)
                ->lockForUpdate()
                ->get([
                    'v.id',
                    'v.groupe_id',
                    'g.nom as groupe_nom',
                    'v.volume_cm',
                    'v.volume_td',
                    'v.volume_tp',
                ]);
            // Un volume modifié s'applique à tous les groupes du module.
            // Un volume inchangé conserve le quota actuel de chaque groupe.
            $volumesGroupesCibles = [];

            foreach ($volumesGroupes as $volumeGroupe) {
                foreach ($volumesFinals as $champ => $volumeReference) {
                    $volumesGroupesCibles[$volumeGroupe->groupe_id][$champ] = (int) $volumeReference !== (int) $module->{$champ}
                        ? (int) $volumeReference
                        : (int) $volumeGroupe->{$champ};
                }
            }

            $promotionsPlanifiees = DB::table('occupation')
                ->where('module_id', $module->id)
                ->where('type', 'SEANCE')
                ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
                ->whereNotNull('promotion_id')
                ->distinct()
                ->pluck('promotion_id');

            $erreursHeuresPlanifiees = [];
            foreach ($promotionsPlanifiees as $promotionId) {
                $resume = GroupVolumeAccounting::summaries(
                    new Collection([$module]),
                    (int) $promotionId
                )[$module->id] ?? null;
                $heuresPlanifiees = $resume['heures_programmees']
                    ?? ModulePayload::hoursScheduled($module, (int) $promotionId);

                foreach (['cm' => 'volume_cm', 'td' => 'volume_td', 'tp' => 'volume_tp'] as $type => $champ) {
                    if ($heuresPlanifiees[$type] > $volumesFinals[$champ]) {
                        $erreursHeuresPlanifiees[$champ][] = "Le volume {$type} ne peut pas être inférieur aux heures déjà planifiées pour la promotion {$promotionId}.";
                    }
                }

                foreach ($resume['volumes_par_groupe'] ?? [] as $volumeGroupe) {
                    $volumesCibles = $volumesGroupesCibles[$volumeGroupe['groupe_id']] ?? null;
                    if ($volumesCibles === null) {
                        continue;
                    }
                    foreach (['cm' => 'volume_cm', 'td' => 'volume_td', 'tp' => 'volume_tp'] as $type => $champ) {
                        if ($volumeGroupe["volume_{$type}_programme"] > $volumesCibles[$champ]) {
                            $erreursHeuresPlanifiees[$champ][] = sprintf(
                                'Le nouveau quota du groupe %s (%d h) est inférieur aux %s h déjà planifiées.',
                                $volumeGroupe['groupe_nom'],
                                $volumesCibles[$champ],
                                $volumeGroupe["volume_{$type}_programme"]
                            );
                        }
                    }
                }
            }
            if ($erreursHeuresPlanifiees !== []) {
                throw ValidationException::withMessages($erreursHeuresPlanifiees);
            }

            $estPlanifie = DB::table('occupation')
                ->where('module_id', $module->id)
                ->where('type', 'SEANCE')
                ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
                ->exists();

            foreach ($volumesGroupes as $volumeGroupe) {
                $volumesIntermediaires = [];
                foreach ($volumesFinals as $champ => $volumeReference) {
                    $volumesIntermediaires[$champ] = min(
                        (int) $volumeGroupe->{$champ},
                        $volumesGroupesCibles[$volumeGroupe->groupe_id][$champ]
                    );
                }

                if ($this->volumesDifferents($volumeGroupe, $volumesIntermediaires)) {
                    DB::table('module_groupe_volume')
                        ->where('id', $volumeGroupe->id)
                        ->update([...$volumesIntermediaires, 'updated_at' => now()]);
                }
            }

            $module->update($validated);

            foreach ($volumesGroupes as $volumeGroupe) {
                $volumesCibles = $volumesGroupesCibles[$volumeGroupe->groupe_id];
                if ($this->volumesDifferents($volumeGroupe, $volumesCibles)) {
                    DB::table('module_groupe_volume')
                        ->where('id', $volumeGroupe->id)
                        ->update([...$volumesCibles, 'updated_at' => now()]);
                }
            }

            return [$module->fresh(), $estPlanifie];
        });

        $avertissement = $estPlanifie
            ? 'Attention : ce module possède déjà des séances planifiées. Vérifiez les emplois du temps concernés.'
            : null;

        return response()->json(ModulePayload::withWarning($module, $avertissement), 200);
    }

    /**
     * @param  array<string, int>  $volumes
     */
    private function volumesDifferents(object $volumeGroupe, array $volumes): bool
    {
        foreach (['volume_cm', 'volume_td', 'volume_tp'] as $champ) {
            if ((int) $volumeGroupe->{$champ} !== $volumes[$champ]) {
                return true;
            }
        }

        return false;
    }
}