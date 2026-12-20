<?php

namespace App\Support\Api;

use App\Models\Module;
use Illuminate\Database\Eloquent\Collection;

final class ModulePayload
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function collection(Collection $modules, int $promotionId): array
    {
        $summaries = GroupVolumeAccounting::summaries($modules, $promotionId);
        $liens = \Illuminate\Support\Facades\DB::table('module_promotion')->whereIn('module_id', $modules->pluck('id'))
            ->get()->groupBy('module_id');

        return $modules->map(function (Module $module) use ($summaries, $liens) {
            $payload = $module->only([
                'id',
                'intitule',
                'volume_cm',
                'volume_td',
                'volume_tp',
                'duree_seance',
                'semestre',
                'filiere_id',
            ]);
            $summary = $summaries[$module->id] ?? [
                'volumes_par_groupe' => [],
                'heures_restantes' => ['cm' => 0, 'td' => 0, 'tp' => 0],
                'heures_programmees' => ['cm' => 0, 'td' => 0, 'tp' => 0],
            ];
            $payload['promotion_ids'] = $liens->get($module->id, collect())->pluck('promotion_id')->map(fn ($i) => (int) $i)->values()->all();
            $payload['volumes_par_groupe'] = $summary['volumes_par_groupe'];
            $payload['heures_restantes'] = $summary['heures_restantes'];
            $payload['heures_programmees'] = $summary['heures_programmees'];

            return $payload;
        })->values()->all();
    }

    public static function withWarning(Module $module, ?string $warning): array
    {
        $payload = $module->only([
            'id',
            'intitule',
            'volume_cm',
            'volume_td',
            'volume_tp',
            'duree_seance',
            'semestre',
            'filiere_id',
        ]);
        if ($warning !== null) {
            $payload['avertissement'] = $warning;
        }

        return $payload;
    }

    /**
     * @return array{cm: float, td: float, tp: float}
     */
    public static function hoursScheduled(Module $module, int $promotionId): array
    {
        $summary = GroupVolumeAccounting::summaries(new Collection([$module]), $promotionId)[$module->id] ?? null;

        return $summary['heures_programmees'] ?? ['cm' => 0.0, 'td' => 0.0, 'tp' => 0.0];
    }
}