<?php

namespace App\Support\Assistant;

use Carbon\Carbon;
use Illuminate\Support\Str;

/** Lit la question : texte normalisé, dates, moment de la journée, intention. */
class Analyse
{
    public const JOURS = ['lundi' => 1, 'mardi' => 2, 'mercredi' => 3, 'jeudi' => 4, 'vendredi' => 5, 'samedi' => 6, 'dimanche' => 7];

    public string $texte;

    public function __construct(public string $brut, private ?Carbon $maintenant = null)
    {
        $this->maintenant ??= now();
        $this->texte = self::normaliser($brut);
    }

    public static function normaliser(string $t): string
    {
        $t = (string) preg_replace('/[^a-z0-9\/\-: ]+/', ' ', Str::lower(Str::ascii($t)));
        // Le tiret ne reste que dans les dates (2027-01-14) : « après-midi » devient « apres midi ».
        $t = (string) preg_replace('/(?<![0-9])-|-(?![0-9])/', ' ', $t);

        return trim((string) preg_replace('/\s+/', ' ', $t));
    }

    public function maintenant(): bool
    {
        return $this->contient('maintenant|en ce moment|actuellement|temps reel');
    }

    public function contient(string $motif): bool
    {
        // Délimiteur « ~ » : les motifs peuvent contenir des « / » (dates).
        return (bool) preg_match('~'.$motif.'~', $this->texte);
    }

    /** Demandes que l'assistant ne satisfait jamais : données personnelles ou planning d'une autre personne. */
    public function sensible(): ?string
    {
        if ($this->contient('mot de passe|mdp|identifiant|login|e mail|email|\\bmail\\b|telephone|portable|numero de tel|adresse (mail|electronique)|matricule|salaire|bulletin|releve de notes|liste des (etudiants|utilisateurs|enseignants|comptes|eleves)|(tous|toutes) les (etudiants|utilisateurs|enseignants|comptes|eleves)')) {
            return 'PERSONNEL';
        }
        if ($this->contient('(planning|emploi du temps|cours|seances?) (de|du|d) (m|mr|mme|monsieur|madame|prof|professeur|enseignant|etudiant|eleve|l etudiant|l enseignant)\\b')) {
            return 'AUTRUI';
        }

        return null;
    }

    /** @return string PLANNING|SALLES|VOLUMES|FERIES|LIBRE */
    public function intention(): string
    {
        $t = $this->texte;
        if ($this->contient('\bferie|\bvacances|\bconges?\b')) {
            return 'FERIES';
        }
        if ($this->contient('\b(salle|salles|amphi|amphis|amphitheatre|labo|laboratoire|laboratoires)\b') && $this->contient('libre|disponible|dispo|occupe|reserv')) {
            return 'SALLES';
        }
        if ($this->contient('\b(heure|heures|volume|volumes)\b') && $this->contient('reste|restant|planifi|programm|combien')) {
            return 'VOLUMES';
        }
        if ($this->contient('combien d heure')) {
            return 'VOLUMES';
        }
        if ($this->contient('planning|emploi du temps|prochain cours|mes cours|mes seances|quel cours|quels cours|ai je cours|ai je|\bcours\b.*(demain|aujourd|semaine|lundi|mardi|mercredi|jeudi|vendredi|samedi)') ) {
            return 'PLANNING';
        }

        return 'LIBRE';
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string} début, fin, libellé de la période demandée */
    public function periode(string $defaut = 'aujourdhui'): array
    {
        $jour = $this->maintenant->copy()->startOfDay();
        $libelle = null;
        $t = $this->texte;

        if (preg_match('/\b(\d{4})-(\d{2})-(\d{2})\b/', $t, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $debut = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3])->startOfDay();
            $libelle = 'le '.$debut->format('d/m/Y');
        } elseif (preg_match('/\b(\d{1,2})\/(\d{1,2})(?:\/(\d{4}))?\b/', $t, $m) && checkdate((int) $m[2], (int) $m[1], (int) ($m[3] ?? $jour->year))) {
            $debut = Carbon::create((int) ($m[3] ?? $jour->year), (int) $m[2], (int) $m[1])->startOfDay();
            $libelle = 'le '.$debut->format('d/m/Y');
        } elseif ($this->contient('semaine derniere|semaine passee')) {
            $debut = $jour->copy()->subWeek()->startOfWeek();

            return [$debut, $debut->copy()->endOfWeek()->endOfDay(), 'la semaine dernière'];
        } elseif ($this->contient('\\bhier\\b')) {
            $debut = $jour->copy()->subDay();
            $libelle = 'hier';
        } elseif ($this->contient('apres demain')) {
            $debut = $jour->copy()->addDays(2);
            $libelle = 'après-demain';
        } elseif ($this->contient('\bdemain\b')) {
            $debut = $jour->copy()->addDay();
            $libelle = 'demain';
        } elseif ($this->contient('semaine prochaine')) {
            $debut = $jour->copy()->addWeek()->startOfWeek();

            return [$debut, $debut->copy()->endOfWeek()->endOfDay(), 'la semaine prochaine'];
        } elseif ($this->contient('cette semaine|la semaine')) {
            return [$jour->copy()->startOfWeek(), $jour->copy()->endOfWeek()->endOfDay(), 'cette semaine'];
        } elseif ($jourSemaine = $this->jourDeSemaine()) {
            $debut = $jour->copy();
            while ($debut->isoWeekday() !== $jourSemaine) {
                $debut->addDay();
            }
            $libelle = 'le '.array_search($jourSemaine, self::JOURS, true).' '.$debut->format('d/m');
        } elseif ($this->contient('aujourd')) {
            $debut = $jour->copy();
            $libelle = "aujourd'hui";
        } elseif ($defaut === 'semaine') {
            return [$this->maintenant->copy(), $jour->copy()->addDays(7)->endOfDay(), 'les 7 prochains jours'];
        } else {
            $debut = $jour->copy();
            $libelle = "aujourd'hui";
        }

        return [$debut, $debut->copy()->endOfDay(), $libelle];
    }

    private function jourDeSemaine(): ?int
    {
        foreach (self::JOURS as $nom => $n) {
            if ($this->contient("\\b$nom\\b")) {
                return $n;
            }
        }

        return null;
    }

    /** Plage horaire à l'intérieur d'un jour : « de 10h à 12h », matin, après-midi, soir. */
    public function plageHoraire(Carbon $jour): array
    {
        if (preg_match('/\b(\d{1,2})\s*h\s*(\d{2})?\s*(?:a|-)\s*(\d{1,2})\s*h\s*(\d{2})?/', $this->texte, $m)) {
            return [$jour->copy()->setTime((int) $m[1], (int) ($m[2] ?? 0)), $jour->copy()->setTime((int) $m[3], (int) ($m[4] ?? 0)), sprintf(' de %dh à %dh', $m[1], $m[3])];
        }
        if ($this->contient('apres midi')) {
            return [$jour->copy()->setTime(13, 0), $jour->copy()->setTime(18, 0), ' l’après-midi'];
        }
        if ($this->contient('\bmatin\b')) {
            return [$jour->copy()->setTime(8, 0), $jour->copy()->setTime(12, 0), ' le matin'];
        }
        if ($this->contient('\bsoir\b')) {
            return [$jour->copy()->setTime(18, 0), $jour->copy()->setTime(21, 0), ' le soir'];
        }

        return [$jour->copy()->setTime(8, 0), $jour->copy()->setTime(18, 0), ' dans la journée (8h à 18h)'];
    }

    public function typeSalle(): ?string
    {
        if ($this->contient('\btp\b|labo')) {
            return 'LABO';
        }
        if ($this->contient('amphi')) {
            return 'AMPHI';
        }
        if ($this->contient('salle de cours|salle de td|\btd\b')) {
            return 'SALLE';
        }

        return null;
    }

    public function typeSeance(): ?string
    {
        foreach (['cm', 'td', 'tp'] as $t) {
            if ($this->contient("\\b$t\\b")) {
                return strtoupper($t);
            }
        }

        return null;
    }
}