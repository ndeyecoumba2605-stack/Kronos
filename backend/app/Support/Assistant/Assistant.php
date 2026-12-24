<?php

namespace App\Support\Assistant;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class Assistant
{
    /** @return array{reponse: string, source: string, intention: string, donnees?: array} */
    public function repondre(User $u, string $question): array
    {
        $analyse = new Analyse($question);
        $donnees = new Donnees($u);
        $sensible = $analyse->sensible();
        // Une salle citée par son numéro oriente vers sa fiche (occupation du jour, ou historique).
        $salle = $sensible ? null : $donnees->salleCitee($analyse);
        $intention = match (true) {
            (bool) $sensible => 'REFUS',
            $salle && $analyse->contient('historique|passe|etait occup|ete occup') => 'HISTORIQUE',
            $salle && $analyse->contient('occup|libre|reserv|planning|disponible|utilis|seance|cours') => 'OCCUPATION',
            default => $analyse->intention(),
        };

        $resultat = match ($intention) {
            'REFUS' => $this->refusSensible($u, $sensible),
            'HISTORIQUE' => $this->historique($analyse, $donnees, $salle),
            'OCCUPATION' => $this->occupationSalle($analyse, $donnees, $salle),
            'PLANNING' => $this->planning($analyse, $donnees),
            'SALLES' => $this->salles($analyse, $donnees),
            'VOLUMES' => $this->volumes($analyse, $donnees),
            'FERIES' => $this->feries($donnees),
            default => $this->libre($u, $analyse, $donnees, $question),
        };

        DB::table('assistant_requete')->insert([
            'utilisateur_id' => $u->id, 'intention' => $intention, 'source' => $resultat['source'], 'created_at' => now(),
        ]);

        return ['intention' => $intention] + $resultat + ['statut' => 'OK'];
    }

    // ----- Réponses calculées par le serveur : exactes, sans IA, sans quota -----

    private function planning(Analyse $a, Donnees $d): array
    {
        [$debut, $fin, $libelle] = $a->periode('semaine');
        $r = $d->planning($debut, $fin);
        if (! $r['ok']) {
            return $this->refus($d->utilisateur(), $r['message']);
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
        if ($a->maintenant() && $d->utilisateur()->role === 'SCOLARITE') {
            return $this->tempsReel($a, $d);
        }
        if ($a->maintenant()) {
            [$debut, $fin, $libelle, $plage] = [now(), now()->addHour(), 'maintenant', ' (dans l’heure qui vient)'];
        } else {
            [$jour, , $libelle] = $a->periode('aujourdhui');
            [$debut, $fin, $plage] = $a->plageHoraire($jour);
        }
        $r = $d->sallesLibres($debut, $fin, $a->typeSalle());
        if (! $r['ok']) {
            return $this->refus($d->utilisateur(), $r['message']);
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

    /** Service de scolarité : qui occupe quelle salle à cet instant. */
    private function tempsReel(Analyse $a, Donnees $d): array
    {
        $r = $d->occupationTempsReel($a->typeSalle());
        if (! $r['ok']) {
            return $this->refus($d->utilisateur(), $r['message']);
        }
        $occupees = array_values(array_filter($r['salles'], fn ($x) => $x['occupee']));
        $libres = array_values(array_filter($r['salles'], fn ($x) => ! $x['occupee']));
        $lignes = array_map(fn ($x) => sprintf('- %s : %s, %s–%s', $x['numero'], $x['titre'], Carbon::parse($x['debut'])->utc()->format('H:i'), Carbon::parse($x['fin'])->utc()->format('H:i')), array_slice($occupees, 0, 20));
        $texte = 'À '.now()->format('H:i').', '.count($occupees).' salle(s) occupée(s) sur '.count($r['salles']).($occupees ? " :\n".implode("\n", $lignes) : '.');
        $texte .= $libres ? "\n\nLibres (".count($libres).') : '.implode(', ', array_slice(array_column($libres, 'numero'), 0, 25)) : '';

        return ['reponse' => $texte, 'source' => 'REGLES', 'donnees' => ['salles' => $r['salles']]];
    }

    private function occupationSalle(Analyse $a, Donnees $d, object $salle): array
    {
        [$jour, , $libelle] = $a->periode('aujourdhui');
        $r = $d->occupationSalle($salle, $jour);
        if (! $r['ok']) {
            return $this->refus($d->utilisateur(), $r['message']);
        }
        if ($r['seances'] === []) {
            return ['reponse' => "La salle {$salle->numero} n’a aucune séance confirmée $libelle : elle est libre.", 'source' => 'REGLES', 'donnees' => ['seances' => []]];
        }

        return [
            'reponse' => "Occupation de la salle {$salle->numero} ($libelle) :\n".implode("\n", array_map([Donnees::class, 'ligneCreneau'], $r['seances'])),
            'source' => 'REGLES', 'donnees' => ['seances' => $r['seances']],
        ];
    }

    /** Service de scolarité : séances passées d'une salle. Sans période précisée : les 7 derniers jours. */
    private function historique(Analyse $a, Donnees $d, object $salle): array
    {
        if ($a->contient('hier|semaine derniere|semaine passee|aujourd|cette semaine|\\d{1,2}/\\d{1,2}|\\d{4}-\\d{2}-\\d{2}|lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche')) {
            [$debut, $fin, $libelle] = $a->periode('aujourdhui');
        } else {
            [$debut, $fin, $libelle] = [now()->subDays(7)->startOfDay(), now(), 'les 7 derniers jours'];
        }
        $r = $d->historiqueSalle($salle, $debut, $fin);
        if (! $r['ok']) {
            return $this->refus($d->utilisateur(), $r['message']);
        }
        if ($r['seances'] === []) {
            return ['reponse' => "Aucune séance confirmée ou annulée dans la salle {$salle->numero} ($libelle).", 'source' => 'REGLES', 'donnees' => ['seances' => []]];
        }
        $liste = array_slice($r['seances'], 0, 30);

        return [
            'reponse' => 'Historique de la salle '.$salle->numero." ($libelle) : ".count($r['seances'])." séance(s) :\n".implode("\n", array_map(fn ($x) => Donnees::ligneCreneau($x, true), $liste)),
            'source' => 'REGLES', 'donnees' => ['seances' => $r['seances']],
        ];
    }

    private function volumes(Analyse $a, Donnees $d): array
    {
        $r = $d->volumes($a);
        if (! $r['ok']) {
            return $this->refus($d->utilisateur(), $r['message']);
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
            return $this->indisponible($u, 'L’assistant intelligent n’est pas encore configuré, je ne peux donc répondre qu’aux questions ci-dessous.', 'La clé GEMINI_API_KEY est absente de backend/.env.');
        }
        if ($this->quotaAtteint($u)) {
            return ['source' => 'QUOTA', 'statut' => 'QUOTA', 'reponse' => 'Vous avez atteint la limite de questions libres pour aujourd’hui (elle se renouvelle demain).'."\n\n".$this->capacites($u)];
        }

        $r = GeminiClient::generer(Guide::CONSIGNES, $this->contexte($u, $d), $question);
        if (! $r['ok']) {
            $message = match ($r['raison']) {
                'LIMITE' => 'Le service d’IA est momentanément saturé : réessayez dans une minute.',
                'CONFIGURATION' => 'L’assistant intelligent est mal configuré : prévenez l’administrateur.',
                default => 'L’assistant intelligent est momentanément indisponible.',
            };

            return $this->indisponible($u, $message, $r['detail'] ?? null);
        }

        // Réponses codées prévues dans les consignes : le texte affiché est toujours clair.
        $code = strtoupper(trim($r['texte'], " \t\n\r.\"'«»"));
        if ($code === 'HORS_SUJET') {
            return ['source' => 'IA', 'statut' => 'HORS_SUJET', 'reponse' => "Cette question ne concerne pas Kronos ni votre vie universitaire : je ne peux pas y répondre.\n\n".$this->capacites($u)];
        }
        if ($code === 'INCONNU') {
            return ['source' => 'IA', 'statut' => 'INCONNU', 'reponse' => "Je n’ai pas cette information : elle ne figure ni dans le guide de la plateforme ni dans vos données. Pour en savoir plus, adressez-vous au responsable de votre filière ou à l’administration.\n\n".$this->capacites($u)];
        }

        return ['source' => 'IA', 'reponse' => $r['texte']];
    }

    // ----- Refus et indisponibilités : toujours une explication claire et ce qui reste possible -----

    private function refus(User $u, string $message): array
    {
        return ['source' => 'REGLES', 'statut' => 'REFUS', 'reponse' => $message."\n\n".$this->capacites($u)];
    }

    private function refusSensible(User $u, string $categorie): array
    {
        $message = $categorie === 'AUTRUI'
            ? 'Je ne communique que votre propre planning, pas celui d’une autre personne.'
            : 'Je ne communique pas de données personnelles (adresses e-mail, téléphones, mots de passe, matricules, listes de personnes) dans cette discussion.';
        $page = match ($u->role) {
            'RESPONSABLE' => $categorie === 'AUTRUI' ? ' Les emplois du temps de votre filière se consultent dans le menu « Emploi du temps », et vos étudiants dans « Étudiants et délégués ».' : ' Vos étudiants se consultent dans le menu « Étudiants et délégués ».',
            'ADMINISTRATEUR' => ' Les comptes se consultent dans la page « Utilisateurs ».',
            default => ' Ces informations restent réservées aux personnes autorisées, depuis leur propre espace.',
        };

        return ['source' => 'REGLES', 'statut' => 'REFUS', 'reponse' => $message.$page."\n\n".$this->capacites($u)];
    }

    /** Échec du service d'IA : message clair, ce qui reste possible, et la cause technique pour l'administrateur seulement. */
    private function indisponible(User $u, string $message, ?string $detail): array
    {
        $texte = $message."\n\n".$this->capacites($u);
        if ($u->role === 'ADMINISTRATEUR' && $detail) {
            $texte .= "\n\nDétail technique (visible par l’administrateur uniquement) : $detail\nLa commande « php artisan assistant:diagnostic » aide à trouver la cause.";
        }

        return ['source' => 'ERREUR', 'statut' => 'INDISPONIBLE', 'reponse' => $texte];
    }

    /** Ce que l'assistant sait faire pour ce rôle. */
    public function capacites(User $u): string
    {
        $occupation = 'l’occupation d’une salle un jour donné (« La salle S101 est-elle occupée lundi ? »)';
        $lignes = match ($u->role) {
            'ETUDIANT' => ['votre planning (« Quel est mon planning demain ? », « Quel est mon prochain cours ? »)', 'les prochains jours fériés et vacances'],
            'ENSEIGNANT' => ['votre planning (« Quel est mon prochain cours ? »)', 'les heures restant à planifier d’un module (« Combien d’heures de TD reste-t-il pour le module Bases de données ? »)', $occupation, 'les prochains jours fériés et vacances'],
            'RESPONSABLE', 'ADMINISTRATEUR' => ['les salles libres (« Quelles salles de TP sont libres demain matin ? »)', $occupation, 'les heures restant à planifier d’un module', 'les prochains jours fériés et vacances'],
            'SCOLARITE' => ['les salles occupées en ce moment (« Quelles salles sont occupées en ce moment ? »)', 'les salles libres (« Quelles salles sont libres demain matin ? »)', $occupation, 'l’historique d’une salle (« Historique de la salle S101 la semaine dernière »)', 'les prochains jours fériés et vacances'],
            default => ['les prochains jours fériés et vacances'],
        };

        return "Ce que je peux vous donner :\n- ".implode("\n- ", $lignes)."\n- des explications sur le fonctionnement de Kronos (si l’assistant intelligent est disponible)";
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