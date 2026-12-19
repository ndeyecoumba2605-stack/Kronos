<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModulePromotionController extends Controller
{
    /** GET /modules/{id}/promotions : promotions qui suivent ce module (liste vide = toutes). */
    public function index(Request $request, int $id)
    {
        $module = $this->module($request, $id);

        return response()->json(['data' => $this->liste($module->id)]);
    }

    /** PUT /modules/{id}/promotions {"promotion_ids": [1, 2]} : remplace la liste. */
    public function update(Request $request, int $id)
    {
        $module = $this->module($request, $id);
        $data = $request->validate([
            'promotion_ids' => ['present', 'array'],
            'promotion_ids.*' => ['integer', 'distinct'],
        ]);

        $valides = DB::table('promotion')->where('filiere_id', $module->filiere_id)->pluck('id')->all();
        if (array_diff($data['promotion_ids'], $valides) !== []) {
            throw ValidationException::withMessages(['promotion_ids' => ['Une promotion n’appartient pas à la filière de ce module.']]);
        }

        DB::transaction(function () use ($module, $data) {
            Module::whereKey($module->id)->lockForUpdate()->first();
            // On ne retire pas une promotion qui a déjà des séances sur ce module.
            if ($data['promotion_ids'] !== []) {
                $retirees = DB::table('module_promotion')->where('module_id', $module->id)
                    ->whereNotIn('promotion_id', $data['promotion_ids'])->pluck('promotion_id');
                foreach ($retirees as $promotionId) {
                    $n = DB::table('occupation')->where('type', 'SEANCE')->where('statut', '!=', 'ANNULEE')
                        ->where('module_id', $module->id)->where('promotion_id', $promotionId)->count();
                    if ($n > 0) {
                        throw ValidationException::withMessages(['promotion_ids' => ["$n séance(s) sont déjà planifiées pour une promotion retirée."]]);
                    }
                }
            }
            DB::table('module_promotion')->where('module_id', $module->id)->delete();
            DB::table('module_promotion')->insert(array_map(
                fn ($pid) => ['module_id' => $module->id, 'promotion_id' => $pid], $data['promotion_ids']
            ));
        });

        return response()->json(['data' => $this->liste($module->id)]);
    }

    private function module(Request $request, int $id): Module
    {
        $module = Module::with('filiere')->findOrFail($id);
        $user = $request->user();
        abort_unless(
            $user->role === 'ADMINISTRATEUR'
                || ($user->role === 'RESPONSABLE' && (int) $module->filiere?->responsable_id === (int) $user->id),
            403,
            'Vous ne gérez pas la filière de ce module.'
        );

        return $module;
    }

    private function liste(int $moduleId): array
    {
        return DB::table('module_promotion as mp')->join('promotion as p', 'p.id', '=', 'mp.promotion_id')
            ->where('mp.module_id', $moduleId)->orderBy('p.nom')
            ->get(['p.id', 'p.nom', 'p.annee'])->map(fn ($p) => ['id' => (int) $p->id, 'nom' => $p->nom, 'annee' => $p->annee])->all();
    }
}