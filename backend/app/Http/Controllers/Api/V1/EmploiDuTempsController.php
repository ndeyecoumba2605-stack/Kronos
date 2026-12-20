<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmploiDuTemps;
use App\Models\Filiere;
use App\Models\Groupe;
use App\Models\Occupation;
use App\Models\SerieSeance;
use App\Models\Disponibilite;
use App\Models\Module;
use App\Models\Notification;
use App\Models\Promotion;
use App\Models\Salle;
use App\Models\User;
use App\Support\Api\CalendrierScolaire;
use App\Support\Api\ProgrammeModules;
use App\Support\Api\PropositionAutomatique;
use App\Support\Api\TeacherAssignment;
use App\Support\Api\SeancePayload;
use App\Support\Api\StudentScheduleConflict;
use App\Support\Api\GroupVolumeAccounting;
use App\Support\Api\ScheduleConflict;
use App\Support\Api\TeacherAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class EmploiDuTempsController extends Controller
{
    private function conflit(string $type, string $message)
    {
        return response()->json([
            'message' => $message,
            'code' => 'CONFLIT',
            'conflits' => [[
                'type' => $type,
                'message' => $message,
            ]],
        ], 409);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        if (!in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT', 'ETUDIANT'])) {
            return response()->json(['message' => 'Accès interdit.'], 403);
        }
        $query = EmploiDuTemps::query()->with('promotion:id,nom,annee');
        if (in_array($user->role, ['ENSEIGNANT', 'ETUDIANT'])) {
            $query->where('statut', 'PUBLIE');
        } elseif ($request->filled('statut')) {
            $query->where('statut', $request->statut);
        }
        if ($request->filled('filiere_id')) {
            $query->where('filiere_id', $request->filiere_id);
        }
        if ($request->filled('promotion_id')) {
            $query->where('promotion_id', $request->promotion_id);
        }
        if ($user->role === 'RESPONSABLE') {
            $query->whereHas('filiere', function ($q) use ($user) {
                $q->where('responsable_id', $user->id);
            });
        } elseif ($user->role === 'ETUDIANT') {
            $promotion = Promotion::with('filiere')->find($user->promotion_id);
            abort_if(!$promotion, 422, 'Aucune promotion n’est affectée à cet étudiant.');
            $query->where('filiere_id', $promotion->filiere_id)
                ->where(fn ($q) => $q->whereNull('promotion_id')->orWhere('promotion_id', $promotion->id));
        }
        return response()->json($query->orderByDesc('created_at')->get());
    }
    public function store(Request $request)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut créer un emploi du temps.'], 403);
        }
        $data = $request->validate([
            'semestre' => ['required', 'string', 'max:20'],
            'filiere_id' => ['required', 'integer', 'exists:filiere,id'],
            'promotion_id' => ['nullable', 'integer', 'exists:promotion,id'],
            // Emploi du temps hebdomadaire : n'importe quel jour de la semaine, ramené au lundi
            'semaine_debut' => ['nullable', 'date'],
        ]);
        $semaineDebut = isset($data['semaine_debut'])
            ? Carbon::parse($data['semaine_debut'])->startOfWeek(Carbon::MONDAY)->toDateString()
            : null;
        $filiere = Filiere::where('id', $data['filiere_id'])->where('responsable_id', $user->id)->first();
        if (!$filiere) {
            return response()->json(['message' => 'Vous ne pouvez pas créer un emploi du temps pour cette filière.'], 403);
        }
        $promotionId = $data['promotion_id'] ?? null;
        if ($promotionId && ! Promotion::where('id', $promotionId)->where('filiere_id', $data['filiere_id'])->exists()) {
            return response()->json(['message' => 'Cette promotion n’appartient pas à la filière choisie.'], 422);
        }
        if (
            $semaineDebut
            && EmploiDuTemps::where('filiere_id', $data['filiere_id'])->whereDate('semaine_debut', $semaineDebut)
                ->when($promotionId, fn ($q) => $q->where('promotion_id', $promotionId), fn ($q) => $q->whereNull('promotion_id'))
                ->exists()
        ) {
            return response()->json(['message' => $promotionId
                ? 'Un emploi du temps existe déjà pour cette promotion et cette semaine.'
                : 'Un emploi du temps existe déjà pour cette filière et cette semaine.'], 422);
        }
        $emploi = EmploiDuTemps::create([
            'semestre' => $data['semestre'],
            'semaine_debut' => $semaineDebut,
            'filiere_id' => $data['filiere_id'],
            'promotion_id' => $promotionId,
            'statut' => 'BROUILLON',
            'version' => 1,
            'date_publication' => null,
        ]);
        return response()->json($emploi->load('promotion:id,nom,annee'), 201);
    }
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        if (!in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT', 'ETUDIANT'])) {
            return response()->json(['message' => 'Accès interdit.'], 403);
        }
        $emploi = EmploiDuTemps::with([
            'filiere',
            'promotion:id,nom,annee',
            'seances.module',
            'seances.enseignant',
            'seances.salle',
            'seances.serie',
            'seances.groupes'
        ])->findOrFail($id);
        if (in_array($user->role, ['ENSEIGNANT', 'ETUDIANT']) && $emploi->statut !== 'PUBLIE') {
            return response()->json(['message' => 'Cet emploi du temps n’est pas encore publié.'], 403);
        }
        if ($user->role === 'RESPONSABLE' && $emploi->filiere->responsable_id != $user->id) {
            return response()->json(['message' => 'Vous ne pouvez pas consulter cet emploi du temps.'], 403);
        }
        if ($user->role === 'ETUDIANT') {
            $promotion = Promotion::find($user->promotion_id);
            abort_if(
                !$promotion
                || (int) $promotion->filiere_id !== (int) $emploi->filiere_id,
                403,
                'Cet emploi du temps ne correspond pas à votre filière.'
            );
            abort_if(
                $emploi->promotion_id && (int) $emploi->promotion_id !== (int) $promotion->id,
                403,
                'Cet emploi du temps concerne une autre promotion.'
            );
        }
        $payload = $emploi->only([
            'id',
            'semestre',
            'statut',
            'version',
            'date_publication',
            'filiere_id',
            'promotion_id',
            'semaine_debut',
        ]);
        $payload['promotion'] = $emploi->promotion;
        $seances = $emploi->seances;
        if ($user->role === 'ETUDIANT') {
            $groupeIds = $user->groupes()->pluck('groupe.id');
            $seances = $seances->filter(function (Occupation $seance) use ($groupeIds, $user) {
                if ((int) $seance->promotion_id !== (int) $user->promotion_id) {
                    return false;
                }

                return $seance->groupes->isEmpty()
                    || $seance->groupes->pluck('id')->intersect($groupeIds)->isNotEmpty();
            });
        }
        $payload['seances'] = $seances
            ->map(fn (Occupation $seance) => SeancePayload::seance($seance))
            ->values()
            ->all();

        return response()->json($payload);
    }
    public function destroy(Request $request, int $id)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut supprimer un emploi du temps.'], 403);
        }

        return DB::transaction(function () use ($user, $id) {
            $emploi = EmploiDuTemps::with('filiere')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($emploi->filiere->responsable_id != $user->id) {
                return response()->json(['message' => 'Vous ne gérez pas cette filière.'], 403);
            }

            if ($emploi->statut !== 'BROUILLON') {
                return response()->json(['message' => 'Seul un emploi du temps en brouillon peut être supprimé.'], 422);
            }

            $serieIds = DB::table('occupation')
                ->where('edt_id', $emploi->id)
                ->where('type', 'SEANCE')
                ->whereNotNull('serie_id')
                ->distinct()
                ->pluck('serie_id');

            $emploi->delete();

            if ($serieIds->isNotEmpty()) {
                DB::table('serie_seances')
                    ->whereIn('id', $serieIds)
                    ->whereNotExists(function ($query) {
                        $query->selectRaw('1')
                            ->from('occupation')
                            ->whereColumn('occupation.serie_id', 'serie_seances.id');
                    })
                    ->delete();
            }

            return response()->noContent();
        });
    }
    public function publier(Request $request, int $id)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut publier un emploi du temps.'], 403);
        }
        return DB::transaction(function () use ($user, $id) {
            $emploi = EmploiDuTemps::with('filiere')
                ->lockForUpdate()
                ->findOrFail($id);
            if ($emploi->filiere->responsable_id != $user->id) {
                return response()->json(['message' => 'Vous ne pouvez pas publier cet emploi du temps.'], 403);
            }
            if ($emploi->statut === 'PUBLIE') {
                return response()->json(['message' => 'Cet emploi du temps est déjà publié.'], 422);
            }

            $enAttente = Occupation::where('edt_id', $emploi->id)->where('statut', 'EN_ATTENTE')->count();
            if ($enAttente > 0) {
                return response()->json([
                    'message' => "Publication impossible : $enAttente séance(s) attendent la réponse d’un enseignant.",
                    'code' => 'SEANCES_EN_ATTENTE',
                ], 422);
            }

            $emploi->update([
                'statut' => 'PUBLIE',
                'date_publication' => now()->toDateString(),
            ]);

            $seances = Occupation::where('edt_id', $emploi->id)
                ->where('type', 'SEANCE')
                ->with('groupes')
                ->get();

            $destinataires = $seances
                ->pluck('enseignant_id')
                ->filter()
                ->unique()
                ->map(fn ($id) => (int) $id);

            foreach ($seances as $seance) {
                $etudiants = DB::table('utilisateur')
                    ->where('role', 'ETUDIANT')
                    ->where('promotion_id', $seance->promotion_id);

                if ($seance->groupes->isNotEmpty()) {
                    $etudiants->whereIn('id', DB::table('etudiant_groupe')
                        ->whereIn('groupe_id', $seance->groupes->modelKeys())
                        ->select('utilisateur_id'));
                }

                $destinataires = $destinataires
                    ->merge($etudiants->pluck('id')->map(fn ($id) => (int) $id));
            }

            if ($seances->contains(fn (Occupation $seance) => $seance->salle_id !== null)) {
                $destinataires = $destinataires->merge(
                    DB::table('utilisateur')
                        ->where('role', 'SCOLARITE')
                        ->where('actif', true)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                );
            }

            $rows = $destinataires->unique()->map(fn ($userId) => [
                'message' => 'Un nouvel emploi du temps a été publié.',
                'type' => 'PUBLICATION',
                'canal' => 'APPLICATION',
                'date_envoi' => now(),
                'lue' => false,
                'utilisateur_id' => $userId,
            ])->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                Notification::insert($chunk);
            }

            return response()->json($emploi->fresh(), 200);
        });
    }
    public function ajouterSeance(Request $request, int $id)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut ajouter une séance.'], 403);
        }
        $emploi = EmploiDuTemps::with('filiere')->findOrFail($id);
        if ($emploi->filiere->responsable_id != $user->id) {
            return response()->json(['message' => 'Vous ne gérez pas cette filière.'], 403);
        }
        if ($emploi->statut !== 'BROUILLON') {
            return response()->json(['message' => 'Impossible de modifier un emploi du temps déjà publié.'], 422);
        }
        if ($emploi->promotion_id && ! $request->filled('promotion_id')) {
            $request->merge(['promotion_id' => $emploi->promotion_id]);
        }
        $data = $request->validate([
            'module_id' => ['required', 'integer', 'exists:module,id'],
            'enseignant_id' => ['required', 'integer', 'exists:utilisateur,id'],
            'promotion_id' => ['required', 'integer', 'exists:promotion,id'],
            'groupe_ids' => ['sometimes', 'array'],
            'groupe_ids.*' => ['integer', 'distinct', 'exists:groupe,id'],
            'type_seance' => ['required', 'in:CM,TD,TP'],
            'salle_id' => ['nullable', 'integer', 'exists:salle,id'],
            'en_ligne' => ['sometimes', 'boolean'],
            'debut' => ['required', 'date'],
            'fin' => ['required', 'date', 'after:debut'],
        ]);
        // Emploi du temps hebdomadaire : la séance doit tomber dans sa semaine.
        if ($emploi->semaine_debut) {
            $lundi = Carbon::parse($emploi->semaine_debut)->startOfDay();
            $debutSeance = Carbon::parse($data['debut']);
            if ($debutSeance->lt($lundi) || $debutSeance->gte($lundi->copy()->addDays(7))) {
                return response()->json(['message' => 'La séance doit se situer dans la semaine de cet emploi du temps.'], 422);
            }
        }
        $module = Module::findOrFail($data['module_id']);
        if ($module->filiere_id != $emploi->filiere_id) {
            return response()->json(['message' => 'Ce module ne correspond pas à la filière de cet emploi du temps.'], 422);
        }
        $promotion = Promotion::findOrFail($data['promotion_id']);
        if ($emploi->promotion_id && (int) $emploi->promotion_id !== (int) $promotion->id) {
            return response()->json(['message' => 'Cet emploi du temps concerne une autre promotion.'], 422);
        }
        ProgrammeModules::verifier((int) $data['module_id'], (int) $promotion->id);
        if ($promotion->filiere_id != $emploi->filiere_id) {
            return response()->json(['message' => 'Cette promotion ne correspond pas à la filière de cet emploi du temps.'], 422);
        }
        $enseignant = User::findOrFail($data['enseignant_id']);
        if ($enseignant->role !== 'ENSEIGNANT' || !$enseignant->actif) {
            return response()->json(['message' => 'L’enseignant sélectionné est invalide ou inactif.'], 422);
        }
        if (! TeacherAssignment::allows($enseignant->id, $module->id, $data['type_seance'])) {
            return TeacherAssignment::refus();
        }
        $groupeIds = $data['groupe_ids'] ?? [];
        if (!empty($groupeIds)) {
            $groupesValides = DB::table('groupe')
                ->whereIn('id', $groupeIds)
                ->where('promotion_id', $promotion->id)
                ->when(
                    $promotion->groupes_tp_fixes,
                    fn ($query) => $query->whereNull('module_id'),
                    fn ($query) => $query->where('module_id', $module->id)
                )
                ->count();
            if ($groupesValides !== count($groupeIds)) {
                return response()->json(['message' => 'Un ou plusieurs groupes ne correspondent pas à cette promotion ou à ce module.'], 422);
            }
        }
        $debut = Carbon::parse($data['debut']);
        $fin = Carbon::parse($data['fin']);
        $enLigne = (bool) ($data['en_ligne'] ?? false);
        $disponibilites = Disponibilite::where('enseignant_id', $enseignant->id)->get();
        $aConfirmer = false;
        if (!TeacherAvailability::allows($disponibilites, $debut, $fin, $data['type_seance'], $enLigne)) {
            // Rien de déclaré : la séance devient une proposition.
            $aConfirmer = TeacherAvailability::nonDeclare($disponibilites, $debut, $fin);
        }
        if (!$aConfirmer && !TeacherAvailability::allows($disponibilites, $debut, $fin, $data['type_seance'], $enLigne)) {
            return $this->conflit(
                'ENSEIGNANT_INDISPONIBLE',
                'L’enseignant n’est pas disponible pour ce créneau ou cette modalité.'
            );
        }
        if ($aConfirmer && $debut->isPast()) {
            return response()->json(['message' => 'Impossible de proposer une séance dont le début est passé.'], 422);
        }
        if ($enLigne && !empty($data['salle_id'])) {
            return response()->json([
                'message' => 'Une séance en ligne ne peut pas être associée à une salle.',
            ], 422);
        }
        $salle = null;
        if (!$enLigne) {
            if (empty($data['salle_id'])) {
                return response()->json(['message' => 'Une salle doit être précisée pour une séance en présentiel.'], 422);
            }
            $salle = Salle::findOrFail($data['salle_id']);
            if (!$salle->actif) {
                return response()->json(['message' => 'Cette salle est inactive.'], 422);
            }
            if ($data['type_seance'] === 'TP' && $salle->type !== 'LABO') {
                return response()->json(['message' => 'Une séance de TP doit se dérouler dans un laboratoire.'], 422);
            }
            if (in_array($data['type_seance'], ['CM', 'TD'], true)
                && !in_array($salle->type, ['SALLE', 'AMPHI', 'LABO'], true)) {
                return response()->json(['message' => 'Une séance de CM ou TD doit se dérouler dans une salle, un amphithéâtre ou un laboratoire.'], 422);
            }
            if ($salle->type === 'LABO') {
                $accesAutorise = DB::table('acces_labo')->where('filiere_id', $emploi->filiere_id)->where('salle_id', $salle->id)->exists();
                if (!$accesAutorise) {
                    return response()->json(['message' => 'Cette filière ne possède pas l’accès à ce laboratoire.'], 422);
                }
            }
            $effectifCible = !empty($groupeIds)
                ? (int) DB::table('etudiant_groupe')->whereIn('groupe_id', $groupeIds)->distinct()->count('utilisateur_id')
                : (int) $promotion->effectif;
            if ($salle->capacite < $effectifCible) {
                return $this->conflit(
                    'CAPACITE',
                    'La capacité de la salle est inférieure à l’effectif des groupes ciblés.'
                );
            }
        }

        $proposition = null;
        $seance = DB::transaction(function () use ($data, $emploi, $debut, $fin, $enLigne, $groupeIds, $promotion, $aConfirmer, &$proposition) {
            $module = Module::whereKey($data['module_id'])->lockForUpdate()->firstOrFail();
            Promotion::whereKey($promotion->id)->lockForUpdate()->firstOrFail();

            $dureeHeures = $debut->diffInSeconds($fin, false) / 3600;
            if (GroupVolumeAccounting::remainingForTargets(
                $module,
                (int) $promotion->id,
                $data['type_seance'],
                $groupeIds
            ) < $dureeHeures) {
                return response()->json([
                    'message' => 'Le volume horaire restant est insuffisant pour au moins un groupe ciblé.',
                    'code' => 'VOLUME_DEPASSE',
                ], 422);
            }

            if (ScheduleConflict::teacherExists(
                (int) $data['enseignant_id'],
                $debut->toIso8601String(),
                $fin->toIso8601String()
            )) {
                return $this->conflit('ENSEIGNANT', 'L’enseignant a déjà une séance sur ce créneau.');
            }
            if (!$enLigne && ScheduleConflict::roomExists(
                (int) $data['salle_id'],
                $debut->toIso8601String(),
                $fin->toIso8601String()
            )) {
                return $this->conflit('SALLE', 'La salle est déjà occupée sur ce créneau.');
            }

            if (StudentScheduleConflict::exists(
                (int) $promotion->id,
                $groupeIds,
                $debut->toIso8601String(),
                $fin->toIso8601String()
            )) {
                return $this->conflit(
                    'ETUDIANTS',
                    'Au moins un étudiant ciblé a déjà une séance sur ce créneau.'
                );
            }

            $seance = Occupation::create([
                'type' => 'SEANCE',
                'debut' => $debut,
                'fin' => $fin,
                'statut' => $aConfirmer ? 'EN_ATTENTE' : 'CONFIRMEE',
                'type_seance' => $data['type_seance'],
                'en_ligne' => $enLigne,
                'module_id' => $data['module_id'],
                'promotion_id' => $data['promotion_id'],
                'edt_id' => $emploi->id,
                'enseignant_id' => $data['enseignant_id'],
                'salle_id' => $data['salle_id'] ?? null,
            ]);
            if (!empty($groupeIds)) {
                $seance->groupes()->sync($groupeIds);
            }
            if ($aConfirmer) {
                $seance->load('groupes');
                $proposition = PropositionAutomatique::creer($seance);
            }
            return $seance;
        });

        if (!($seance instanceof Occupation)) {
            return $seance;
        }

        $seance->load(['module', 'promotion', 'enseignant', 'salle', 'groupes', 'serie']);

        return response()->json(SeancePayload::seance($seance) + [
            'proposition' => $proposition ? [
                'id' => (int) $proposition->id,
                'delai_reponse' => $proposition->delai_reponse->utc()->toIso8601String(),
            ] : null,
        ], 201);
    }
    public function ajouterSerie(Request $request, int $id)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut planifier une série de séances.'], 403);
        }
        $emploi = EmploiDuTemps::with('filiere')->findOrFail($id);
        if ($emploi->filiere->responsable_id != $user->id) {
            return response()->json(['message' => 'Vous ne gérez pas cette filière.'], 403);
        }
        if ($emploi->statut !== 'BROUILLON') {
            return response()->json(['message' => 'Impossible de modifier un emploi du temps déjà publié.'], 422);
        }

        if ($emploi->promotion_id && ! $request->filled('promotion_id')) {
            $request->merge(['promotion_id' => $emploi->promotion_id]);
        }
        $data = $request->validate([
            'module_id' => ['required', 'integer', 'exists:module,id'],
            'enseignant_id' => ['required', 'integer', 'exists:utilisateur,id'],
            'promotion_id' => ['required', 'integer', 'exists:promotion,id'],
            'groupe_ids' => ['sometimes', 'array'],
            'groupe_ids.*' => ['integer', 'distinct', 'exists:groupe,id'],
            'groupe_id' => ['sometimes', 'nullable', 'integer', 'exists:groupe,id'],
            'type_seance' => ['required', 'in:CM,TD,TP'],
            'salle_id' => ['nullable', 'integer', 'exists:salle,id'],
            'en_ligne' => ['sometimes', 'boolean'],
            'jour_semaine' => ['required', 'integer', 'between:1,7'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i'],
            'date_debut' => ['required', 'date_format:Y-m-d'],
        ]);

        $module = Module::findOrFail($data['module_id']);
        $promotion = Promotion::findOrFail($data['promotion_id']);
        if ($emploi->promotion_id && (int) $emploi->promotion_id !== (int) $promotion->id) {
            return response()->json(['message' => 'Cet emploi du temps concerne une autre promotion.'], 422);
        }
        ProgrammeModules::verifier((int) $data['module_id'], (int) $promotion->id);
        $enseignant = User::findOrFail($data['enseignant_id']);
        if (array_key_exists('groupe_ids', $data) && !empty($data['groupe_id'])) {
            return response()->json(['message' => 'Utilisez soit groupe_ids, soit groupe_id, mais pas les deux.'], 422);
        }
        $groupeIds = array_map('intval', $data['groupe_ids'] ?? []);
        if ($groupeIds === [] && !empty($data['groupe_id'])) {
            $groupeIds = [(int) $data['groupe_id']];
        }
        $groupes = $groupeIds === []
            ? collect()
            : Groupe::whereIn('id', $groupeIds)->get();

        if ($module->filiere_id != $emploi->filiere_id || $promotion->filiere_id != $emploi->filiere_id) {
            return response()->json(['message' => 'Le module et la promotion doivent appartenir à la filière de cet emploi du temps.'], 422);
        }
        if ($enseignant->role !== 'ENSEIGNANT' || !$enseignant->actif) {
            return response()->json(['message' => 'L’enseignant sélectionné est invalide ou inactif.'], 422);
        }
        if (! TeacherAssignment::allows($enseignant->id, $module->id, $data['type_seance'])) {
            return TeacherAssignment::refus();
        }
        $groupesValides = $groupes->filter(function (Groupe $groupe) use ($promotion, $module) {
            $moduleCompatible = $promotion->groupes_tp_fixes
                ? $groupe->module_id === null
                : (int) $groupe->module_id === (int) $module->id;

            return (int) $groupe->promotion_id === (int) $promotion->id && $moduleCompatible;
        });
        if ($groupesValides->count() !== count(array_unique($groupeIds))) {
            return response()->json(['message' => 'Un ou plusieurs groupes ne correspondent pas à cette promotion ou à ce module.'], 422);
        }

        $heureDebut = Carbon::createFromFormat('!H:i', $data['heure_debut']);
        $heureFin = Carbon::createFromFormat('!H:i', $data['heure_fin']);
        $dureeDemandee = $heureDebut->diffInSeconds($heureFin, false);
        if ($dureeDemandee <= 0) {
            return response()->json(['message' => 'L’heure de fin doit être postérieure à l’heure de début.'], 422);
        }

        $salle = null;
        $enLigne = (bool) ($data['en_ligne'] ?? false);
        if ($enLigne && !empty($data['salle_id'])) {
            return response()->json(['message' => 'Une séance en ligne ne peut pas être associée à une salle.'], 422);
        }
        if (!$enLigne && empty($data['salle_id'])) {
            return response()->json(['message' => 'Une salle doit être précisée pour une séance en présentiel.'], 422);
        }
        if (isset($data['salle_id'])) {
            $salle = Salle::findOrFail($data['salle_id']);
            if (!$salle->actif) {
                return response()->json(['message' => 'Cette salle est inactive.'], 422);
            }
            if ($data['type_seance'] === 'TP' && $salle->type !== 'LABO') {
                return response()->json(['message' => 'Une séance de TP doit se dérouler dans un laboratoire.'], 422);
            }
            if (in_array($data['type_seance'], ['CM', 'TD'], true)
                && !in_array($salle->type, ['SALLE', 'AMPHI', 'LABO'], true)) {
                return response()->json(['message' => 'Une séance de CM ou TD doit se dérouler dans une salle, un amphithéâtre ou un laboratoire.'], 422);
            }
            if ($salle->type === 'LABO' && !DB::table('acces_labo')
                ->where('filiere_id', $emploi->filiere_id)
                ->where('salle_id', $salle->id)
                ->exists()) {
                return response()->json(['message' => 'Cette filière ne possède pas l’accès à ce laboratoire.'], 422);
            }
        }

        return DB::transaction(function () use (
            $data,
            $emploi,
            $module,
            $promotion,
            $enseignant,
            $groupeIds,
            $groupes,
            $salle,
            $dureeDemandee,
            $enLigne
        ) {
            $moduleVerrouille = Module::whereKey($module->id)->lockForUpdate()->firstOrFail();
            Promotion::whereKey($promotion->id)->lockForUpdate()->firstOrFail();
            $heuresRestantes = GroupVolumeAccounting::remainingForTargets(
                $moduleVerrouille,
                (int) $promotion->id,
                $data['type_seance'],
                $groupeIds
            );

            if ($heuresRestantes <= 0) {
                return response()->json([
                    'message' => 'Le volume horaire prévu est déjà entièrement planifié pour la cible sélectionnée.',
                    'erreurs' => ['volume' => ['Aucun volume horaire restant.']],
                ], 422);
            }

            $secondesRestantes = (int) round($heuresRestantes * 3600);
            $dateOccurrence = Carbon::parse($data['date_debut'])->startOfDay();
            while ($dateOccurrence->isoWeekday() !== (int) $data['jour_semaine']) {
                $dateOccurrence->addDay();
            }

            $disponibilites = Disponibilite::where('enseignant_id', $enseignant->id)->get();
            $occurrences = [];
            $heuresPlanifiees = 0.0;
            $calendrier = CalendrierScolaire::pour((int) $promotion->id);
            $datesSautees = [];

            while ($secondesRestantes > 0 && ! $calendrier->apresFin($dateOccurrence)) {
                // Férié ou vacances : on reporte à la semaine suivante.
                if ($periode = $calendrier->periodeNonOuvree($dateOccurrence)) {
                    $datesSautees[] = [
                        'date' => $dateOccurrence->toDateString(),
                        'type' => $periode->type,
                        'libelle' => $periode->libelle,
                    ];
                    $dateOccurrence->addWeek();
                    continue;
                }
                $dureeOccurrence = min($dureeDemandee, $secondesRestantes);
                $debut = Carbon::parse($dateOccurrence->toDateString() . ' ' . $data['heure_debut']);
                $fin = $debut->copy()->addSeconds($dureeOccurrence);
                if (!TeacherAvailability::allows(
                    $disponibilites,
                    $debut,
                    $fin,
                    $data['type_seance'],
                    $enLigne
                )) {
                    return $this->conflit(
                        'ENSEIGNANT_INDISPONIBLE',
                        'Aucune disponibilité adaptée n’est enregistrée pour au moins une occurrence.'
                    );
                }
                $effectifCible = $groupes->isNotEmpty()
                    ? (int) DB::table('etudiant_groupe')->whereIn('groupe_id', $groupeIds)->distinct()->count('utilisateur_id')
                    : (int) $promotion->effectif;
                if (!$enLigne && $salle->capacite < $effectifCible) {
                    return $this->conflit(
                        'CAPACITE',
                        'La capacité de la salle est inférieure à l’effectif concerné.'
                    );
                }
                if (ScheduleConflict::teacherExists(
                    (int) $enseignant->id,
                    $debut->toIso8601String(),
                    $fin->toIso8601String()
                )) {
                    return $this->conflit('ENSEIGNANT', 'L’enseignant a déjà une séance sur une occurrence de la série.');
                }
                if (!$enLigne && ScheduleConflict::roomExists(
                    (int) $salle->id,
                    $debut->toIso8601String(),
                    $fin->toIso8601String()
                )) {
                    return $this->conflit('SALLE', 'La salle est déjà occupée sur une occurrence de la série.');
                }

                $occurrences[] = [
                    'debut' => $debut,
                    'fin' => $fin,
                    'en_ligne' => $enLigne,
                    'salle_id' => $enLigne ? null : $salle->id,
                ];
                $heuresPlanifiees += $dureeOccurrence / 3600;
                $secondesRestantes -= $dureeOccurrence;
                if (StudentScheduleConflict::exists(
                    (int) $promotion->id,
                    $groupeIds,
                    $debut->toIso8601String(),
                    $fin->toIso8601String()
                )) {
                    return $this->conflit(
                        'ETUDIANTS',
                        'Au moins un étudiant ciblé a déjà une séance sur une occurrence de la série.'
                    );
                }

                $dateOccurrence->addWeek();
            }

            if ($occurrences === []) {
                return response()->json(['message' => 'Aucune date disponible avant la fin de l’année scolaire.'], 422);
            }

            $serie = SerieSeance::create([
                'jour_semaine' => $data['jour_semaine'],
                'heure_debut' => $data['heure_debut'],
                'heure_fin' => $data['heure_fin'],
                'date_debut' => $data['date_debut'],
                'type_seance' => $data['type_seance'],
                'module_id' => $module->id,
                'promotion_id' => $promotion->id,
                'groupe_id' => $data['type_seance'] === 'TP' && count($groupeIds) === 1
                    ? $groupeIds[0]
                    : null,
            ]);
            if ($groupeIds !== []) {
                $serie->groupes()->sync($groupeIds);
            }

            $seances = collect($occurrences)->map(function (array $occurrence) use ($data, $emploi, $serie, $groupeIds) {
                $seance = Occupation::create([
                    'type' => 'SEANCE',
                    'debut' => $occurrence['debut'],
                    'fin' => $occurrence['fin'],
                    'statut' => 'CONFIRMEE',
                    'type_seance' => $data['type_seance'],
                    'en_ligne' => $occurrence['en_ligne'],
                    'module_id' => $data['module_id'],
                    'promotion_id' => $data['promotion_id'],
                    'edt_id' => $emploi->id,
                    'enseignant_id' => $data['enseignant_id'],
                    'serie_id' => $serie->id,
                    'salle_id' => $occurrence['salle_id'],
                ]);
                if ($groupeIds !== []) {
                    $seance->groupes()->sync($groupeIds);
                }

                return $seance->load(['groupes']);
            });

            return response()->json([
                'serie_id' => (int) $serie->id,
                'nombre_seances' => $seances->count(),
                'heures_planifiees' => $heuresPlanifiees,
                'heures_non_planifiees' => $secondesRestantes / 3600,
                'dates_sautees' => $datesSautees,
                'seances' => $seances->map(fn (Occupation $seance) => SeancePayload::seance($seance))->all(),
            ], 201);
        });
    }
}