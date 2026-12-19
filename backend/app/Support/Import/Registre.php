<?php

namespace App\Support\Import;

class Registre
{
    /** Dans l'ordre conseillé : chaque type s'appuie sur les précédents. */
    public const TYPES = [
        ImportUtilisateurs::class,
        ImportFilieres::class,
        ImportPromotions::class,
        ImportModules::class,
        ImportModulesPromotions::class,
        ImportHabilitations::class,
        ImportGroupes::class,
        ImportAnnees::class,
        ImportPeriodes::class,
        ImportSalles::class,
        ImportDisponibilites::class,
    ];

    /** @return class-string<Importeur>|null */
    public static function classe(string $cle): ?string
    {
        foreach (self::TYPES as $classe) {
            if ($classe::cle() === $cle) {
                return $classe;
            }
        }

        return null;
    }
}