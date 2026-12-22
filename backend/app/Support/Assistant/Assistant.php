<?php

namespace App\Support\Assistant;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Support\Assistant\Analyse;
use App\Support\Assistant\Donnees;

class Assistant
{
    /** @return array{reponse: string, source: string, intention: string, donnees?: array} */
    public function repondre(User $u, string $question): array
    {
        $analyse = new Analyse($question);
        $donnees = new Donnees($u);
        $intention = $analyse->intention();

        $resultat = match ($intention) {
            'PLANNING' => $this->planning($analyse, $donnees),
            'SALLES' => $this->salles($analyse, $donnees),
            'VOLUMES' => $this->volumes($analyse, $donnees),
            'FERIES' => $this->feries($donnees),
            default => $this->libre($u, $analyse, $donnees, $question),
        };

        DB::table('assistant_requete')->insert([
            'utilisateur_id' => $u->id, 'intention' => $intention, 'source' => $resultat['source'], 'created_at' => now(),
        ]);

        return ['intention' => $intention] + $resultat;
    }

    // ----- Réponses calculées par le serveur : exactes, sans IA, sans quota -----

    private function planning(Analyse $a, Donnees $d): array
    {
        [$debut, $fin, $libelle] = $a->periode('semaine');
        $r = $d->planning($debut, $fin);
        if (! $r['ok']) {
            return ['reponse' => $r['message'], 'source' => 'REGLES'];
        }
        $seances = $r['seances'];
        $maintenant = now();
        if ($a->contient('prochain cours|prochaine seance')) {
            $seances = array_values(array_filter($seances, fn ($s) => ! $s['annulee'] && Carbon::parse($s['fin'])->gt($maintenant)));
            $seances = array_slice($seances, 0, 1);
            $libelle = 'à venir';
        }
        if ($seances === []) {
            return ['reponse' => "Aucune séance n'est prévue ($libelle) dans votre emploi du temps publié.", 'source' => 'REGLES', 'donnees' => ['seances' => []]];
        }

        return [
            'reponse' => "Vos séances ($libelle) :\n".implode("\n", array_map([Donnees::class, 'ligneSeance'], $seances)),
            'source' => 'REGLES', 'donnees' => ['seances' => $seances],
        ];
    }

    private function salles(Analyse $a, Donnees $d): array
    {
        [$jour, , $libelle] = $a->periode('aujourdhui');
        [$debut, $fin, $plage] = $a->plageHoraire($jour);
        $r = $d->sallesLibres($debut, $fin, $a->typeSalle());
        if (! $r['ok']) {
            return ['reponse' => $r['message'], 'source' => 'REGLES'];
        }
        $genre = match ($a->typeSalle()) {'LABO' => 'laboratoire(s)', 'AMPHI' => 'amphithéâtre(s)', 'SALLE' => 'salle(s) de cours', default => 'salle(s)'};
        if ($r['salles'] === []) {
            return ['reponse' => "Aucun $genre n'est libre $libelle,$plage.", 'source' => 'REGLES', 'donnees' => ['salles' => []]];
        }
        $liste = array_map(fn ($s) => "- {$s['numero']} ({$s['capacite']} places".($s['equipements'] ? ', '.implode(', ', $s['equipements']) : '').')', array_slice($r['salles'], 0, 15));

        return [
            'reponse' => count($r['salles'])." $genre libre(s) $libelle,$plage :\n".implode("\n", $liste),
            'source' => 'REGLES', 'donnees' => ['salles' => $r['salles']],
        ];
    }

    private function volumes(Analyse $a, Donnees $d): array
    {
        $r = $d->volumes($a);
        if (! $r['ok']) {
            return ['reponse' => $r['message'], 'source' => 'REGLES'];
        }
        $type = strtolower((string) $a->typeSeance());
        $lignes = array_map(function ($v) use ($type) {
            $types = $type !== '' ? [$type] : ['cm', 'td', 'tp'];
            $reste = implode(', ', array_map(fn ($t) => strtoupper($t).' '.Donnees::heures($v['restantes'][$t] ?? 0).' h', $types));
            $total = implode(', ', array_map(fn ($t) => strtoupper($t).' '.Donnees::heures($v['volumes'][$t] ?? 0).' h', $types));

            return "- {$v['module']} ({$v['filiere']} {$v['promotion']}) : reste à planifier $reste (volume par groupe : $total)";
        }, $r['volumes']);

        return ['reponse' => "Heures restant à planifier :\n".implode("\n", $lignes), 'source' => 'REGLES', 'donnees' => ['volumes' => $r['volumes']]];
    }

    private function feries(Donnees $d): array
    {
        $periodes = $d->feries();
        if ($periodes === []) {
            return ['reponse' => 'Aucun jour férié ni période de vacances n’est enregistré à venir.', 'source' => 'REGLES', 'donnees' => ['periodes' => []]];
        }

        return [
            'reponse' => "Prochains jours fériés et vacances :\n".implode("\n", array_map([Donnees::class, 'ligneFerie'], $periodes)),
            'source' => 'REGLES', 'donnees' => ['periodes' => $periodes],
        ];
    }

    // ----- Questions libres : Gemini, avec des données limitées au rôle de l'utilisateur -----

    private function libre(User $u, Analyse $a, Donnees $d, string $question): array
    {
        if (! GeminiClient::configure()) {
            return ['source' => 'ERREUR', 'reponse' => 'L’assistant intelligent n’est pas encore configuré. Vous pouvez tout de même demander : votre planning, les salles libres, les heures restantes d’un module ou les prochains jours fériés.'];
        }
        if ($this->quotaAtteint($u)) {
            return ['source' => 'QUOTA', 'reponse' => 'La limite de questions libres est atteinte pour aujourd’hui. Les questions sur votre planning, les salles, les volumes horaires et les jours fériés restent disponibles.'];
        }

        $r = GeminiClient::generer(Guide::CONSIGNES, $this->contexte($u, $d), $question);
        if (! $r['ok']) {
            $message = match ($r['raison']) {
                'LIMITE' => 'Le service d’IA est momentanément saturé. Réessayez dans une minute.',
                'CONFIGURATION' => 'L’assistant intelligent est mal configuré : prévenez l’administrateur.',
                default => 'L’assistant intelligent est momentanément indisponible. Réessayez plus tard.',
            };

            return ['source' => 'ERREUR', 'reponse' => $message];
        }

        return ['source' => 'IA', 'reponse' => $r['texte']];
    }

    private function quotaAtteint(User $u): bool
    {
        $depuis = now()->startOfDay();
        $requetes = DB::table('assistant_requete')->where('source', 'IA')->where('created_at', '>=', $depuis);

        return (clone $requetes)->where('utilisateur_id', $u->id)->count() >= (int) config('services.gemini.quota_utilisateur')
            || $requetes->count() >= (int) config('services.gemini.quota_global');
    }

    /** Ce qui part chez Google : jamais de nom, d'e-mail, de matricule ni de donnée d'une autre personne. */
    private function contexte(User $u, Donnees $d): string
    {
        $lignes = ['Date du jour : '.now()->locale('fr')->isoFormat('dddd D MMMM YYYY'), "Rôle de l'utilisateur : {$u->role}"];

        if ($u->role === 'ETUDIANT' && $u->promotion_id) {
            $p = DB::table('promotion as p')->join('filiere as f', 'f.id', '=', 'p.filiere_id')->where('p.id', $u->promotion_id)->first(['p.nom', 'f.code']);
            $lignes[] = "Promotion : {$p->nom}, filière {$p->code}";
        } elseif ($u->role === 'RESPONSABLE') {
            $f = DB::table('filiere')->where('responsable_id', $u->id)->pluck('code')->implode(', ');
            $lignes[] = "Filières gérées : $f";
        }

        if (in_array($u->role, ['ETUDIANT', 'ENSEIGNANT'], true)) {
            $r = $d->planning(now(), now()->addDays(7));
            $seances = $r['ok'] ? array_filter($r['seances'], fn ($s) => ! $s['annulee']) : [];
            $lignes[] = $seances === [] ? 'Séances des 7 prochains jours : aucune.' : "Séances des 7 prochains jours :\n".implode("\n", array_map([Donnees::class, 'ligneSeance'], $seances));
        }
        $feries = $d->feries(5);
        $lignes[] = $feries === [] ? 'Jours fériés et vacances à venir : aucun enregistré.' : "Jours fériés et vacances à venir :\n".implode("\n", array_map([Donnees::class, 'ligneFerie'], $feries));

        return "DONNÉES\n".implode("\n", $lignes)."\n\n".Guide::GUIDE;
    }
}