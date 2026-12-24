<?php

namespace App\Support\Assistant;

use App\Http\Controllers\Api\V1\CalendrierController;
use App\Http\Controllers\Api\V1\FiliereController;
use App\Http\Controllers\Api\V1\SalleController;
use App\Http\Controllers\Api\V1\SalleOccupationController;
use App\Models\Salle;
use App\Models\User;
use App\Support\Api\Messagerie;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Collecte des données pour l'assistant. Les données personnelles et de gestion passent par les contrôleurs
 * existants : l'assistant voit exactement ce que l'utilisateur verrait dans l'application, rien de plus.
 */
class Donnees
{
    private const MOTS_VIDES = ['des', 'les', 'une', 'pour', 'sur', 'avec', 'dans', 'aux', 'est', 'qui', 'que', 'quel', 'quels', 'quelle'];

    public function __construct(private User $u) {}

    public function utilisateur(): User
    {
        return $this->u;
    }

    private function appeler(string $classe, string $methode, array $params, mixed ...$args): array
    {
        $requete = Request::create('/', 'GET', $params);
        $requete->setUserResolver(fn () => $this->u);

        try {
            return ['ok' => true, 'donnees' => app($classe)->{$methode}($requete, ...$args)->getData(true)];
        } catch (HttpException $e) {
            return ['ok' => false, 'message' => $e->getMessage() ?: 'Accès refusé.'];
        } catch (ValidationException) {
            return ['ok' => false, 'message' => 'Demande invalide.'];
        }
    }

    public static function heures(float|int|string|null $h): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format((float) $h, 1, '.', ''), '0'), '.'));
    }

    // ----- Planning personnel (étudiant ou enseignant) -----

    public function planning(Carbon $debut, Carbon $fin): array
    {
        $parametres = ['debut' => $debut->toIso8601String(), 'fin' => $fin->toIso8601String()];

        $retour = match ($this->u->role) {
            'ETUDIANT' => $this->appeler(CalendrierController::class, 'etudiant', $parametres, $this->u->id),
            'ENSEIGNANT' => $this->appeler(CalendrierController::class, 'enseignant', $parametres, $this->u->id),
            default => ['ok' => false, 'message' => 'Le planning personnel concerne les étudiants et les enseignants. Le responsable de filière consulte les emplois du temps depuis le menu « Emploi du temps ».'],
        };
        if (! $retour['ok']) {
            return $retour;
        }

        $seances = collect($retour['donnees'])->sortBy('start')->map(fn ($s) => [
            'module' => $s['module']['intitule'] ?? 'Séance',
            'titre' => $s['title'],
            'debut' => $s['start'],
            'fin' => $s['end'],
            'salle' => $s['salle']['numero'] ?? null,
            'en_ligne' => (bool) $s['enLigne'],
            'annulee' => $s['statut'] === 'ANNULEE',
        ])->values()->all();

        return ['ok' => true, 'seances' => $seances];
    }

    public static function ligneSeance(array $s): string
    {
        $d = Carbon::parse($s['debut'])->utc();
        $lieu = $s['en_ligne'] ? 'en ligne' : ($s['salle'] ? "salle {$s['salle']}" : 'salle à confirmer');

        return sprintf('- %s %s–%s : %s (%s)%s', $d->locale('fr')->isoFormat('ddd D/MM'), $d->format('H:i'), Carbon::parse($s['fin'])->utc()->format('H:i'),
            $s['titre'], $lieu, $s['annulee'] ? ' [annulée]' : '');
    }

    // ----- Salles libres -----

    public function sallesLibres(Carbon $debut, Carbon $fin, ?string $type): array
    {
        // La scolarité n'a pas la recherche de salles libres : on la déduit du calendrier des salles, qu'elle consulte déjà.
        if ($this->u->role === 'SCOLARITE') {
            return $this->sallesLibresParCalendrier($debut, $fin, $type);
        }
        $parametres = ['debut' => $debut->toDateTimeString(), 'fin' => $fin->toDateTimeString()] + ($type ? ['type' => $type] : []);
        $retour = $this->appeler(SalleController::class, 'libres', $parametres);
        if (! $retour['ok']) {
            return $retour['message'] === 'Accès interdit.'
                ? ['ok' => false, 'message' => 'La recherche de salles libres est réservée au responsable de filière et à l’administrateur.']
                : $retour;
        }

        return ['ok' => true, 'salles' => collect($retour['donnees'])->map(fn ($s) => [
            'numero' => $s['numero'], 'type' => $s['type'], 'capacite' => (int) $s['capacite'],
            'equipements' => collect($s['equipements'] ?? [])->pluck('nom')->all(),
        ])->values()->all()];
    }

    private function sallesLibresParCalendrier(Carbon $debut, Carbon $fin, ?string $type): array
    {
        $r = $this->appeler(CalendrierController::class, 'salles', ['date' => $debut->toDateString()] + ($type ? ['type' => $type] : []));
        if (! $r['ok']) {
            return $r;
        }
        $occupees = collect($r['donnees']['evenements'])
            ->filter(fn ($e) => $e['statut'] === 'CONFIRMEE' && Carbon::parse($e['start'])->lt($fin) && Carbon::parse($e['end'])->gt($debut))
            ->pluck('resourceId')->unique()->all();
        $ids = collect($r['donnees']['ressources'])->pluck('id')->reject(fn ($id) => in_array($id, $occupees, true))->all();

        return ['ok' => true, 'salles' => DB::table('salle')->whereIn('id', $ids)->orderBy('numero')->get(['numero', 'type', 'capacite'])
            ->map(fn ($x) => ['numero' => $x->numero, 'type' => $x->type, 'capacite' => (int) $x->capacite, 'equipements' => []])->all()];
    }

    /** Salle citée dans la question (par son numéro), le numéro le plus long l'emportant. */
    public function salleCitee(Analyse $a): ?object
    {
        $texte = ' '.$a->texte.' ';
        $trouvee = null;
        foreach (DB::table('salle')->where('actif', true)->get(['id', 'numero', 'type']) as $salle) {
            $numero = Analyse::normaliser($salle->numero);
            if ($numero !== '' && str_contains($texte, " $numero ") && (! $trouvee || strlen($numero) > strlen(Analyse::normaliser($trouvee->numero)))) {
                $trouvee = $salle;
            }
        }

        return $trouvee;
    }

    /** Qui occupe quelle salle à cet instant (service de scolarité). */
    public function occupationTempsReel(?string $type): array
    {
        $r = $this->appeler(SalleOccupationController::class, 'index', $type ? ['type' => $type] : []);
        if (! $r['ok']) {
            return $r;
        }
        $liste = collect($r['donnees']['data'] ?? $r['donnees']);

        return ['ok' => true, 'salles' => $liste->map(fn ($x) => [
            'numero' => $x['salle']['numero'],
            'occupee' => $x['etat'] === 'OCCUPEE',
            'titre' => $x['seance']['title'] ?? null,
            'debut' => $x['seance']['start'] ?? null,
            'fin' => $x['seance']['end'] ?? null,
        ])->values()->all()];
    }

    /** Séances confirmées d'une salle sur une journée. */
    public function occupationSalle(object $salle, Carbon $jour): array
    {
        $r = $this->appeler(CalendrierController::class, 'salles', ['date' => $jour->toDateString()]);
        if (! $r['ok']) {
            return $r;
        }

        return ['ok' => true, 'seances' => collect($r['donnees']['evenements'])->where('resourceId', (int) $salle->id)
            ->sortBy('start')->map(fn ($e) => ['titre' => $e['title'], 'debut' => $e['start'], 'fin' => $e['end'], 'annulee' => $e['statut'] === 'ANNULEE'])->values()->all()];
    }

    /** Passé d'une salle sur une période (service de scolarité). */
    public function historiqueSalle(object $salle, Carbon $debut, Carbon $fin): array
    {
        $r = $this->appeler(SalleController::class, 'historique', ['debut' => $debut->toDateTimeString(), 'fin' => $fin->toDateTimeString()], Salle::findOrFail($salle->id));
        if (! $r['ok']) {
            return $r;
        }

        return ['ok' => true, 'seances' => collect($r['donnees'])->map(fn ($e) => [
            'titre' => $e['title'], 'debut' => $e['start'], 'fin' => $e['end'], 'annulee' => $e['statut'] === 'ANNULEE',
        ])->values()->all()];
    }

    public static function ligneCreneau(array $s, bool $avecDate = false): string
    {
        $d = Carbon::parse($s['debut'])->utc();

        return sprintf('- %s%s–%s : %s%s', $avecDate ? $d->locale('fr')->isoFormat('ddd D/MM ') : '', $d->format('H:i'),
            Carbon::parse($s['fin'])->utc()->format('H:i'), $s['titre'], $s['annulee'] ? ' [annulée]' : '');
    }

    // ----- Volumes horaires -----

    public function volumes(Analyse $a): array
    {
        if (! in_array($this->u->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT'], true)) {
            return ['ok' => false, 'message' => 'Le suivi des volumes horaires est réservé aux enseignants, aux responsables de filière et à l’administrateur.'];
        }

        $filieres = match ($this->u->role) {
            'ADMINISTRATEUR' => DB::table('filiere')->pluck('id')->all(),
            'RESPONSABLE' => Messagerie::filieresGerees($this->u),
            default => Messagerie::filieresDeEnseignant($this->u->id),
        };
        $modules = DB::table('module')->whereIn('filiere_id', $filieres)->get(['id', 'intitule', 'filiere_id']);

        $mots = $this->mots($a->texte);
        $notes = $modules->map(function ($m) use ($mots) {
            $propres = $this->mots(Analyse::normaliser($m->intitule));

            return ['module' => $m, 'cle' => implode(' ', $propres), 'score' => $propres === [] ? 0 : count(array_intersect($propres, $mots)) / count($propres)];
        })->filter(fn ($x) => $x['score'] >= 0.75);

        if ($notes->isEmpty()) {
            return ['ok' => false, 'message' => 'Je n’ai pas reconnu le module. Indiquez son intitulé, par exemple : « Combien d’heures de TD reste-t-il pour le module Bases de données ? ».'];
        }
        $meilleur = $notes->max('score');
        $retenus = $notes->where('score', $meilleur);
        if ($retenus->pluck('cle')->unique()->count() > 1) {
            return ['ok' => false, 'message' => 'Plusieurs modules correspondent : '.$retenus->pluck('module.intitule')->unique()->take(5)->implode(' ; ').'. Précisez lequel.'];
        }

        $lignes = [];
        foreach ($retenus as $x) {
            $module = $x['module'];
            $filiere = DB::table('filiere')->where('id', $module->filiere_id)->first(['id', 'code']);
            // Promotions du programme du module ; sans programme, toutes celles de la filière.
            $liees = DB::table('module_promotion')->where('module_id', $module->id)->pluck('promotion_id');
            $promotions = DB::table('promotion')->where('filiere_id', $module->filiere_id)
                ->when($liees->isNotEmpty(), fn ($q) => $q->whereIn('id', $liees))->orderBy('nom')->get(['id', 'nom']);
            foreach ($promotions as $promotion) {
                $r = $this->appeler(FiliereController::class, 'modules', ['promotion_id' => $promotion->id, 'tous' => 1], $filiere->id);
                if (! $r['ok']) {
                    continue;
                }
                $ligne = collect($r['donnees'])->firstWhere('id', $module->id);
                if ($ligne) {
                    $lignes[] = [
                        'module' => $module->intitule, 'filiere' => $filiere->code, 'promotion' => $promotion->nom,
                        'restantes' => $ligne['heures_restantes'], 'volumes' => ['cm' => $ligne['volume_cm'], 'td' => $ligne['volume_td'], 'tp' => $ligne['volume_tp']],
                    ];
                }
            }
        }

        return $lignes === [] ? ['ok' => false, 'message' => 'Aucun volume trouvé pour ce module.'] : ['ok' => true, 'volumes' => $lignes];
    }

    private function mots(string $normalise): array
    {
        return array_values(array_unique(array_filter(explode(' ', $normalise),
            fn ($m) => (strlen($m) >= 3 || ctype_digit($m)) && ! in_array($m, self::MOTS_VIDES, true))));
    }

    // ----- Jours fériés et vacances : information publique -----

    public function feries(int $limite = 6): array
    {
        return DB::table('periode_calendrier')->whereIn('type', ['FERIE', 'VACANCES'])
            ->whereDate('fin', '>=', now()->toDateString())->orderBy('debut')->limit($limite)
            ->get(['type', 'debut', 'fin', 'libelle'])
            ->map(fn ($p) => ['type' => $p->type, 'debut' => substr($p->debut, 0, 10), 'fin' => substr($p->fin, 0, 10), 'libelle' => $p->libelle])->all();
    }

    public static function ligneFerie(array $p): string
    {
        $d = Carbon::parse($p['debut'])->format('d/m/Y');
        $quand = $p['debut'] === $p['fin'] ? "le $d" : "du $d au ".Carbon::parse($p['fin'])->format('d/m/Y');

        return "- {$p['libelle']} : $quand";
    }
}