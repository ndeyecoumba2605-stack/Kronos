<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\User;
use App\Models\Salle;
use App\Models\Promotion;
use App\Support\Api\ModulePayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FiliereController extends Controller
{
     // Vérifier le rôle de l'utilisateur
    private function verifierRole(Request $request, array $roles): void
    {
        abort_unless(
            $request->user() &&
            in_array($request->user()->role, $roles),
            403,
            'Accès interdit.'
        );
    }

    // 1. Lister les filières
    public function index(Request $request): JsonResponse
    {
        $this->verifierRole($request, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT',
            'ETUDIANT'
        ]);

        $user = $request->user();
        $filieres = Filiere::query();

        if ($user->role === 'RESPONSABLE') {
            $filieres->where('responsable_id', $user->id);
        } elseif ($user->role === 'ETUDIANT') {
            $promotion = Promotion::whereKey($user->promotion_id)->first();
            abort_if(!$promotion, 422, 'Aucune promotion n’est affectée à cet étudiant.');
            $filieres->whereKey($promotion->filiere_id);
        }

        $filieres = $filieres->orderBy('nom')->get();

        return response()->json($filieres, 200);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $this->verifierRole($request, ['ADMINISTRATEUR']);

        $filiere = Filiere::findOrFail($id);
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('filiere', 'code')->ignore($filiere->id)],
            'nom' => ['sometimes', 'required', 'string', 'max:150'],
            'responsable_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('utilisateur', 'id')->where('role', 'RESPONSABLE'),
            ],
        ]);

        $filiere->update($data);

        return response()->json($filiere->fresh(), 200);
    }

    // 2. Créer une filière
    public function store(Request $request): JsonResponse
    {
        $this->verifierRole($request, ['ADMINISTRATEUR']);

        $data = $request->validate([
            'code' => 'required|string|max:20|unique:filiere,code',
            'nom' => 'required|string|max:150',
            'responsable_id' => [
                'required',
                'integer',
                Rule::exists('utilisateur', 'id')
            ],
        ]);

        $responsable = User::findOrFail($data['responsable_id']);

        if ($responsable->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'L’utilisateur sélectionné doit avoir le rôle RESPONSABLE.'
            ], 422);
        }

        $filiere = Filiere::create($data);

        return response()->json($filiere, 201);
    }

    // 3. Lister les modules d'une filière
    public function modules(Request $request, int $id): JsonResponse
    {
        $this->verifierRole($request, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT'
        ]);

        $filiere = Filiere::findOrFail($id);

        if (
            $request->user()->role === 'RESPONSABLE'
            && (int) $filiere->responsable_id !== (int) $request->user()->id
        ) {
            abort(403, 'Vous ne gérez pas cette filière.');
        }

        $filters = $request->validate([
            'promotion_id' => ['required', 'integer', 'exists:promotion,id'],
        ]);
        $promotion = Promotion::where('filiere_id', $filiere->id)
            ->findOrFail($filters['promotion_id']);

        // Les modules au programme de la promotion, plus ceux qui n'ont encore aucune promotion (ouverts à toutes).
        // ?tous=1 : tous les modules de la filière, pour pouvoir les rattacher.
        $modules = Module::where('filiere_id', $filiere->id)
            ->when(! $request->boolean('tous'), fn ($q) => $q->where(
                fn ($w) => $w->whereIn('id', DB::table('module_promotion')->where('promotion_id', $promotion->id)->select('module_id'))
                    ->orWhereNotIn('id', DB::table('module_promotion')->select('module_id'))
            ))
            ->when($request->filled('semestre'), fn ($q) => $q->where('semestre', strtoupper((string) $request->input('semestre'))))
            ->orderByRaw('semestre IS NULL')
            ->orderBy('semestre')
            ->orderBy('intitule')
            ->get();

        return response()->json(ModulePayload::collection($modules, (int) $promotion->id), 200);
    }

    // 4. Ajouter un module à une filière
    public function ajouterModule(Request $request, int $id): JsonResponse
    {
        $this->verifierRole($request, [
            'ADMINISTRATEUR',
            'RESPONSABLE'
        ]);

        $filiere = Filiere::findOrFail($id);

        // Un responsable ne peut intervenir que sur ses filières
        if (
            $request->user()->role === 'RESPONSABLE' &&
            $filiere->responsable_id != $request->user()->id
        ) {
            abort(403, 'Vous ne pouvez pas ajouter un module à cette filière.');
        }

        $data = $request->validate([
            'intitule' => 'required|string|max:200',
            'volume_cm' => 'required|integer|min:0',
            'volume_td' => 'required|integer|min:0',
            'volume_tp' => 'required|integer|min:0',
            'duree_seance' => 'required|integer|min:1',
            'semestre' => 'nullable|in:S1,S2,S3,S4,S5,S6',
            'promotion_ids' => 'sometimes|array',
            'promotion_ids.*' => 'integer|distinct',
        ]);
        $promotionIds = $data['promotion_ids'] ?? [];
        unset($data['promotion_ids']);
        if (array_diff($promotionIds, Promotion::where('filiere_id', $filiere->id)->pluck('id')->all()) !== []) {
            return response()->json(['message' => 'Une promotion n’appartient pas à cette filière.'], 422);
        }

        if (
            $data['volume_cm'] +
            $data['volume_td'] +
            $data['volume_tp'] <= 0
        ) {
            return response()->json([
                'message' => 'La somme des volumes horaires doit être supérieure à zéro.'
            ], 422);
        }

        $module = DB::transaction(function () use ($data, $filiere, $promotionIds) {
            $module = Module::create([
                ...$data,
                'filiere_id' => $filiere->id,
            ]);
            foreach ($promotionIds as $promotionId) {
                DB::table('module_promotion')->insert(['module_id' => $module->id, 'promotion_id' => $promotionId]);
            }

            return $module;
        });

        return response()->json($module->setAttribute('promotion_ids', array_values(array_map('intval', $promotionIds))), 201);
    }

    // 5. Autoriser des laboratoires pour une filière
    public function autoriserLabos(Request $request, int $id): JsonResponse
    {
        $this->verifierRole($request, ['ADMINISTRATEUR']);

        $filiere = Filiere::findOrFail($id);

        $data = $request->validate([
            'salle_ids' => 'required|array',
            'salle_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('salle', 'id')
            ],
        ]);

        $filiere->labos()->sync($request->salle_ids);
        return response()->json($filiere->fresh(), 200);
    }

    public function promotions(Request $request, int $id): JsonResponse
    {
        $filiere = Filiere::findOrFail($id);

        $user = $request->user();

        abort_unless(
            in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT', 'ETUDIANT'], true),
            403,
            'Accès interdit.'
        );

        if (
            $user->role === 'RESPONSABLE'
            && (int) $filiere->responsable_id !== (int) $user->id
        ) {
            abort(403, 'Vous ne gérez pas cette filière.');
        }

        if ($user->role === 'ETUDIANT') {
            abort_if(
                !$user->promotion_id
                || (int) Promotion::whereKey($user->promotion_id)->value('filiere_id') !== (int) $filiere->id,
                403,
                'Vous ne pouvez consulter que les promotions de votre filière.'
            );
        }

        return response()->json($filiere->promotions, 200);
    }

    public function ajouterPromotion(Request $request, int $id)
    {
        $user = $request->user();

        $filiere = Filiere::findOrFail($id);

        // Vérification des autorisations
        if (
            $user->role !== 'ADMINISTRATEUR' &&
            !(
                $user->role === 'RESPONSABLE' &&
                $filiere->responsable_id === $user->id
            )
        ) {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $validated = $request->validate([
            'nom' => 'required|string|max:100',
            'annee' => 'required|string|max:9',
            'effectif' => 'required|integer|min:0',
            'groupes_tp_fixes' => 'sometimes|boolean',
        ]);

        $promotion = $filiere->promotions()->create($validated);

        return response()->json($promotion, 201);
    }
}