<?php

namespace App\Support\Import;

use App\Models\Module;
use Illuminate\Support\Facades\DB;

class ImportModules extends Importeur
{
    private array $vues = [];

    public static function cle(): string { return 'modules'; }

    public static function libelle(): string { return 'Modules (maquette)'; }

    public static function description(): string { return 'Crée les modules d’une filière avec leurs volumes horaires par groupe.'; }

    public static function colonnes(): array
    {
        return [
            self::col('filiere_code', true, 'Code d’une filière existante', 'GL'),
            self::col('intitule', true, 'Intitulé du module', 'Bases de données'),
            self::col('volume_cm', true, 'Heures de CM', '20'),
            self::col('volume_td', true, 'Heures de TD', '10'),
            self::col('volume_tp', true, 'Heures de TP', '10'),
            self::col('duree_seance', true, 'Durée d’une séance en heures (entier)', '2'),
            self::col('semestre', false, 'S1 à S6 (facultatif)', 'S3'),
            self::col('promotions', false, 'Noms des promotions qui suivent ce module, séparés par | (toutes si vide). Importez les promotions avant.', 'L2|L3'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        $filiere = $this->filiere($this->texte($l, 'filiere_code'));
        $intitule = $this->texte($l, 'intitule');
        $volumes = [$this->entier($l, 'volume_cm'), $this->entier($l, 'volume_td'), $this->entier($l, 'volume_tp')];
        $duree = $this->entier($l, 'duree_seance');

        if (! $filiere) {
            return $this->erreur('Filière inconnue : '.($this->texte($l, 'filiere_code') ?? '(vide)').'.');
        }
        if ($intitule === null || mb_strlen($intitule) > 200) {
            return $this->erreur('L’intitulé est obligatoire (200 caractères au plus).');
        }
        foreach ($volumes as $v) {
            if (! is_int($v) || $v < 0) {
                return $this->erreur('Les volumes CM, TD et TP doivent être des entiers positifs ou nuls.');
            }
        }
        if (array_sum($volumes) <= 0) {
            return $this->erreur('La somme des volumes horaires doit être supérieure à zéro.');
        }
        if (! is_int($duree) || $duree < 1) {
            return $this->erreur('La durée d’une séance doit être un entier d’au moins 1 heure.');
        }
        $semestre = $this->texte($l, 'semestre');
        if ($semestre !== null) {
            $semestre = strtoupper($semestre);
            $semestre = ctype_digit($semestre) ? "S$semestre" : $semestre;
            if (! in_array($semestre, ['S1', 'S2', 'S3', 'S4', 'S5', 'S6'], true)) {
                return $this->erreur('Semestre invalide : S1 à S6.');
            }
        }
        $promotionIds = [];
        foreach ($this->liste($l, 'promotions') as $nomPromotion) {
            $trouvees = DB::table('promotion')->where('filiere_id', $filiere->id)->whereRaw('LOWER(nom) = ?', [mb_strtolower($nomPromotion)])->pluck('id');
            if ($trouvees->isEmpty()) {
                return $this->erreur("Promotion inconnue dans cette filière : $nomPromotion.");
            }
            $promotionIds = array_merge($promotionIds, $trouvees->all());
        }
        if (DB::table('module')->where('filiere_id', $filiere->id)->whereRaw('LOWER(intitule) = ?', [mb_strtolower($intitule)])->exists()) {
            return ['ignore' => 'Module déjà existant dans cette filière.'];
        }
        $cle = $filiere->id.'|'.mb_strtolower($intitule);
        if (isset($this->vues[$cle])) {
            return $this->erreur("Ce module apparaît déjà à la ligne {$this->vues[$cle]}.");
        }
        $this->vues[$cle] = $numero;

        return [
            'apercu' => ['filiere' => $filiere->code, 'intitule' => $intitule, 'volumes' => implode('/', $volumes)],
            'ecrire' => function () use ($filiere, $intitule, $volumes, $duree, $promotionIds, $semestre) {
                $module = Module::create([
                    'filiere_id' => $filiere->id, 'intitule' => $intitule, 'volume_cm' => $volumes[0], 'volume_td' => $volumes[1],
                    'volume_tp' => $volumes[2], 'duree_seance' => $duree, 'semestre' => $semestre,
                ]);
                foreach (array_unique($promotionIds) as $promotionId) {
                    DB::table('module_promotion')->insertOrIgnore(['module_id' => $module->id, 'promotion_id' => $promotionId]);
                }
            },
        ];
    }
}