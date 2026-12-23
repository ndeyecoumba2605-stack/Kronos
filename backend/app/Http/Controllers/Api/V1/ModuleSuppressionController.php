<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ModuleSuppressionController extends Controller
{
    /**
     * DELETE /modules/{id}
     *
     * ADMINISTRATEUR, ou RESPONSABLE pour ses filières.
     */
    public function __invoke(Request $request, int $id)
    {
        $module = Module::with('filiere')->find($id);

        if (! $module) {
            return response()->json(['message' => 'Module introuvable.'], 404);
        }

        $user = $request->user();
        $autorise = $user->role === 'ADMINISTRATEUR'
            || ($user->role === 'RESPONSABLE' && $module->filiere?->responsable_id == $user->id);

        if (! $autorise) {
            return response()->json(['message' => 'Vous n\'êtes pas autorisé à supprimer ce module.'], 403);
        }

        return DB::transaction(function () use ($id) {
            $module = Module::whereKey($id)->lockForUpdate()->firstOrFail();

            // Les séances (même annulées) font partie de l'historique : on ne les efface pas.
            if (DB::table('occupation')->where('module_id', $id)->exists()
                || DB::table('serie_seances')->where('module_id', $id)->exists()) {
                return response()->json([
                    'message' => 'Ce module a des séances dans un emploi du temps (y compris annulées) : il ne peut pas être supprimé.',
                ], 409);
            }

            // Groupes propres à ce module. Les volumes, habilitations et promotions liés sont supprimés en cascade.
            DB::table('groupe')->where('module_id', $id)->delete();
            $module->delete();

            return response()->json(['message' => 'Module supprimé.']);
        });
    }
}