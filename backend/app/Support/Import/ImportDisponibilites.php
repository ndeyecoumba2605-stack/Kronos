<?php

namespace App\Support\Import;

use App\Models\Disponibilite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportDisponibilites extends Importeur
{
    private const JOURS = ['lundi' => 1, 'mardi' => 2, 'mercredi' => 3, 'jeudi' => 4, 'vendredi' => 5, 'samedi' => 6, 'dimanche' => 7];

    /** Créneaux de la grille (mêmes valeurs que CRENEAUX dans frontend/src/utils/dates.js). */
    private const CRENEAUX = [['08:00', '10:00'], ['10:00', '12:00'], ['14:00', '16:00'], ['16:00', '18:00']];

    private array $vues = [];

    private array $periodes = [];

    public static function cle(): string { return 'disponibilites'; }

    public static function libelle(): string { return 'Disponibilités des enseignants'; }

    public static function description(): string
    {
        return 'Une ligne par plage hebdomadaire (DISPONIBLE : jour, heures, modalité), découpée automatiquement en créneaux de 2 h (08-10, 10-12, 14-16, 16-18), ou par période d’absence (INDISPONIBLE : dates et motif). Sans disponibilité déclarée, la séance est envoyée à l’enseignant pour confirmation.';
    }

    public static function colonnes(): array
    {
        return [
            self::col('enseignant_email', true, 'E-mail d’un compte ENSEIGNANT existant', 'moussa.ndiaye@uam.edu.sn'),
            self::col('nature', false, 'DISPONIBLE (défaut) ou INDISPONIBLE', 'DISPONIBLE'),
            self::col('jour', false, 'DISPONIBLE : lundi à dimanche (ou 1 à 7)', 'lundi'),
            self::col('heure_debut', false, 'DISPONIBLE : heure de début', '08:00'),
            self::col('heure_fin', false, 'DISPONIBLE : heure de fin', '18:00'),
            self::col('modalite', false, 'DISPONIBLE : PRESENTIEL, EN_LIGNE ou LES_DEUX (défaut)', 'LES_DEUX'),
            self::col('date_debut', false, 'INDISPONIBLE : premier jour ; DISPONIBLE : début de validité (facultatif)', ''),
            self::col('date_fin', false, 'INDISPONIBLE : dernier jour ; DISPONIBLE : fin de validité (facultatif)', ''),
            self::col('motif', false, 'INDISPONIBLE : raison (obligatoire)', 'Mission'),
        ];
    }

    /** Créneaux de la grille entièrement contenus dans la plage [début, fin]. */
    private static function creneauxCouverts(string $debut, string $fin): array
    {
        return array_values(array_filter(self::CRENEAUX, fn ($c) => $c[0] >= $debut && $c[1] <= $fin));
    }

    protected function analyser(array $l, int $numero): array
    {
        $enseignant = $this->utilisateurParEmail($this->texte($l, 'enseignant_email'), 'ENSEIGNANT');
        $nature = strtoupper($this->texte($l, 'nature') ?? 'DISPONIBLE');
        $debut = $this->heure($l, 'heure_debut');
        $fin = $this->heure($l, 'heure_fin');
        $dateDebut = $this->date($l, 'date_debut');
        $dateFin = $this->date($l, 'date_fin');
        $motif = $this->texte($l, 'motif');

        if (! $enseignant) {
            return $this->erreur('Aucun compte ENSEIGNANT avec cet e-mail : '.($this->texte($l, 'enseignant_email') ?? '(vide)').'.');
        }
        if (! in_array($nature, ['DISPONIBLE', 'INDISPONIBLE'], true)) {
            return $this->erreur('Nature invalide : DISPONIBLE ou INDISPONIBLE.');
        }
        if ($debut === false || $fin === false || $dateDebut === false || $dateFin === false) {
            return $this->erreur('Heure ou date illisible (heures : 08:00 ; dates : AAAA-MM-JJ ou JJ/MM/AAAA).');
        }
        if ($dateDebut && $dateFin && $dateFin < $dateDebut) {
            return $this->erreur('La date de fin précède la date de début.');
        }

        if ($nature === 'DISPONIBLE') {
            $jourTexte = $this->texte($l, 'jour');
            $jour = $jourTexte === null ? null : (self::JOURS[Str::lower(Str::ascii($jourTexte))] ?? (ctype_digit($jourTexte) ? (int) $jourTexte : null));
            $modalite = strtoupper($this->texte($l, 'modalite') ?? 'LES_DEUX');
            if ($jour === null || $jour < 1 || $jour > 7) {
                return $this->erreur('Jour obligatoire : lundi à dimanche (ou 1 à 7).');
            }
            if ($debut === null || $fin === null || $fin <= $debut) {
                return $this->erreur('Heures obligatoires, la fin devant suivre le début.');
            }
            if (! in_array($modalite, ['PRESENTIEL', 'EN_LIGNE', 'LES_DEUX'], true)) {
                return $this->erreur('Modalité invalide : PRESENTIEL, EN_LIGNE ou LES_DEUX.');
            }
            $creneaux = self::creneauxCouverts($debut, $fin);
            if (! $creneaux) {
                return $this->erreur('Aucun créneau complet dans cette plage (créneaux : 08:00-10:00, 10:00-12:00, 14:00-16:00, 16:00-18:00).');
            }

            $lignes = array_map(fn ($c) => [
                'enseignant_id' => $enseignant->id, 'nature' => 'DISPONIBLE', 'modalite' => $modalite, 'jour_semaine' => $jour,
                'heure_debut' => $c[0], 'heure_fin' => $c[1], 'date_debut' => $dateDebut ?: null, 'date_fin' => $dateFin ?: null, 'motif' => null,
            ], $creneaux);

            // Déjà existant seulement si TOUS les créneaux de la plage existent.
            $existe = collect($creneaux)->every(fn ($c) => DB::table('disponibilite')
                ->where('enseignant_id', $enseignant->id)->where('nature', 'DISPONIBLE')
                ->where('modalite', $modalite)->where('jour_semaine', $jour)
                ->whereRaw("to_char(heure_debut, 'HH24:MI') = ?", [$c[0]])
                ->whereRaw("to_char(heure_fin, 'HH24:MI') = ?", [$c[1]])->exists());
            $cle = implode('|', [$enseignant->id, 'D', $modalite, $jour, $debut, $fin]);
            $detail = $jour." $debut-$fin (".count($creneaux).' créneau'.(count($creneaux) > 1 ? 'x' : '').')';
        } else {
            if (! is_string($dateDebut) || ! is_string($dateFin)) {
                return $this->erreur('Une indisponibilité demande date_debut et date_fin.');
            }
            if ($motif === null || mb_strlen($motif) > 255) {
                return $this->erreur('Le motif est obligatoire pour une indisponibilité (255 caractères au plus).');
            }
            $lignes = [[
                'enseignant_id' => $enseignant->id, 'nature' => 'INDISPONIBLE', 'modalite' => null, 'jour_semaine' => null,
                'heure_debut' => $debut, 'heure_fin' => $fin, 'date_debut' => $dateDebut, 'date_fin' => $dateFin, 'motif' => $motif,
            ]];
            $existe = DB::table('disponibilite')->where('enseignant_id', $enseignant->id)->where('nature', 'INDISPONIBLE')
                ->whereDate('date_debut', '<=', $dateFin)->whereDate('date_fin', '>=', $dateDebut)->exists();
            foreach ($this->periodes[$enseignant->id] ?? [] as [$d, $f, $ligne]) {
                if ($d <= $dateFin && $f >= $dateDebut) {
                    return $this->erreur("Cette période chevauche celle de la ligne $ligne.");
                }
            }
            $this->periodes[$enseignant->id][] = [$dateDebut, $dateFin, $numero];
            $cle = null;
            $detail = "$dateDebut → $dateFin";
        }

        if ($existe) {
            return ['ignore' => $nature === 'DISPONIBLE' ? 'Créneau déjà existant.' : 'Une indisponibilité existe déjà sur ces dates.'];
        }
        if ($cle !== null) {
            if (isset($this->vues[$cle])) {
                return $this->erreur("Ce créneau apparaît déjà à la ligne {$this->vues[$cle]}.");
            }
            $this->vues[$cle] = $numero;
        }

        return [
            'apercu' => ['enseignant' => $enseignant->email, 'nature' => $nature, 'detail' => $detail],
            'ecrire' => function () use ($lignes) {
                foreach ($lignes as $ligne) {
                    Disponibilite::create($ligne);
                }
            },
        ];
    }
}