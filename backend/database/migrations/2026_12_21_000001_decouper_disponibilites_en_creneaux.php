<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1) Un créneau de la grille (08-10, 10-12, 14-16, 16-18) par ligne « large »
        DB::unprepared(<<<'SQL'
            INSERT INTO disponibilite (nature, modalite, jour_semaine, heure_debut, heure_fin, date_debut, date_fin, motif, enseignant_id)
            SELECT DISTINCT d.nature, d.modalite, d.jour_semaine, c.debut, c.fin, d.date_debut, d.date_fin, NULL, d.enseignant_id
            FROM disponibilite d
            JOIN (VALUES ('08:00'::time, '10:00'::time), ('10:00', '12:00'), ('14:00', '16:00'), ('16:00', '18:00')) AS c(debut, fin)
              ON d.heure_debut <= c.debut AND d.heure_fin >= c.fin
            WHERE d.nature = 'DISPONIBLE'
              AND NOT (d.heure_debut = c.debut AND d.heure_fin = c.fin)
              AND NOT EXISTS (
                SELECT 1 FROM disponibilite x
                WHERE x.enseignant_id = d.enseignant_id AND x.nature = 'DISPONIBLE'
                  AND x.jour_semaine = d.jour_semaine
                  AND x.heure_debut = c.debut AND x.heure_fin = c.fin
                  AND x.date_debut IS NOT DISTINCT FROM d.date_debut
                  AND x.date_fin   IS NOT DISTINCT FROM d.date_fin
              );
        SQL);

        // 2) Suppression des lignes qui ne correspondent pas exactement à un créneau
        DB::unprepared(<<<'SQL'
            DELETE FROM disponibilite d
            WHERE d.nature = 'DISPONIBLE'
              AND NOT EXISTS (
                SELECT 1
                FROM (VALUES ('08:00'::time, '10:00'::time), ('10:00', '12:00'), ('14:00', '16:00'), ('16:00', '18:00')) AS c(debut, fin)
                WHERE d.heure_debut = c.debut AND d.heure_fin = c.fin
              );
        SQL);
    }

    public function down(): void
    {
        // Non réversible : les lignes larges d'origine ne sont pas conservées.
    }
};