<?php

namespace App\Support\Api;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProgrammeModules
{
    /** Un module rattaché à des promotions n'est enseigné qu'à celles-ci ; sans rattachement, il est ouvert à toutes. */
    public static function verifier(int $moduleId, int $promotionId): void
    {
        $liens = DB::table('module_promotion')->where('module_id', $moduleId);
        if ((clone $liens)->exists() && ! (clone $liens)->where('promotion_id', $promotionId)->exists()) {
            throw ValidationException::withMessages(['module_id' => ['Ce module n’est pas au programme de cette promotion.']]);
        }
    }
}