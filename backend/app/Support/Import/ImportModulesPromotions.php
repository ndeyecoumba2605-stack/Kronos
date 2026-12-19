<?php

namespace App\Support\Import;

use Illuminate\Support\Facades\DB;

class ImportModulesPromotions extends Importeur
{
    private array $vues = [];

    public static function cle(): string { return 'modules_promotions'; }

    public static function libelle(): string { return 'Modules par promotion'; }

    public static function description(): string
    {
        return 'Indique quelles promotions suivent quels modules (une ligne par module et par promotion). Une promotion ne voit que les modules de son programme. Un module sans promotion reste ouvert à toutes. Importez modules et promotions avant.';
    }

    public static function colonnes(): array
    {
        return [
            self::col('filiere_code', true, 'Code de la filière', 'GL'),
            self::col('module', true, 'Intitulé exact du module', 'Bases de données'),
            self::col('promotion', true, 'Nom de la promotion', 'Licence 3'),
            self::col('annee', false, 'Année, si le nom de la promotion existe plusieurs fois', '2026-2027'),
        ];
    }

    protected function analyser(array $l, int $numero): array
    {
        $filiere = $this->filiere($this->texte($l, 'filiere_code'));
        $intitule = $this->texte($l, 'module');
        [$promotionId, $erreur] = $this->promotion($this->texte($l, 'filiere_code'), $this->texte($l, 'promotion'), $this->texte($l, 'annee'));

        if (! $filiere) {
            return $this->erreur('Filière inconnue : '.($this->texte($l, 'filiere_code') ?? '(vide)').'.');
        }
        $module = $intitule === null ? null : DB::table('module')->where('filiere_id', $filiere->id)
            ->whereRaw('LOWER(intitule) = ?', [mb_strtolower($intitule)])->first();
        if (! $module) {
            return $this->erreur('Module introuvable dans cette filière : '.($intitule ?? '(vide)').'.');
        }
        if ($erreur) {
            return $this->erreur($erreur);
        }
        if (DB::table('module_promotion')->where('module_id', $module->id)->where('promotion_id', $promotionId)->exists()) {
            return ['ignore' => 'Déjà au programme de cette promotion.'];
        }
        $cle = "{$module->id}|$promotionId";
        if (isset($this->vues[$cle])) {
            return $this->erreur("Cette association apparaît déjà à la ligne {$this->vues[$cle]}.");
        }
        $this->vues[$cle] = $numero;

        return [
            'apercu' => ['module' => $module->intitule, 'promotion_id' => $promotionId],
            'ecrire' => fn () => DB::table('module_promotion')->insertOrIgnore(['module_id' => $module->id, 'promotion_id' => $promotionId]),
        ];
    }
}