<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module', function (Blueprint $table) {
            // S1 à S6. Nul = semestre non précisé (anciennes données).
            $table->string('semestre', 2)->nullable();
            $table->index(['filiere_id', 'semestre']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE module ADD CONSTRAINT module_semestre_ck CHECK (semestre IS NULL OR semestre IN ('S1','S2','S3','S4','S5','S6'))");
        }
    }

    public function down(): void
    {
        Schema::table('module', function (Blueprint $table) {
            $table->dropIndex(['filiere_id', 'semestre']);
            $table->dropColumn('semestre');
        });
    }
};