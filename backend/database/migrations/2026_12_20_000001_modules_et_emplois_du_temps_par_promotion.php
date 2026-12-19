<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Programme : les promotions qui suivent un module. Aucun lien = module ouvert à toutes les promotions de la filière.
        Schema::create('module_promotion', function (Blueprint $table) {
            $table->foreignId('module_id')->constrained('module')->cascadeOnDelete();
            $table->foreignId('promotion_id')->constrained('promotion')->cascadeOnDelete();
            $table->primary(['module_id', 'promotion_id']);
            $table->index('promotion_id');
        });

        // Un emploi du temps peut concerner une seule promotion (nul = toute la filière, comme avant).
        Schema::table('emploi_du_temps', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->constrained('promotion')->restrictOnDelete();
            $table->index(['filiere_id', 'promotion_id']);
            // L'unicité filière + semaine devient filière + promotion + semaine.
            $table->dropUnique('edt_filiere_semaine_unique');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX edt_filiere_promotion_semaine_unique ON emploi_du_temps (filiere_id, COALESCE(promotion_id, 0), semaine_debut)');
        } else {
            Schema::table('emploi_du_temps', fn (Blueprint $table) => $table->unique(['filiere_id', 'promotion_id', 'semaine_debut'], 'edt_filiere_promotion_semaine_unique'));
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS edt_filiere_promotion_semaine_unique');
        Schema::table('emploi_du_temps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->unique(['filiere_id', 'semaine_debut'], 'edt_filiere_semaine_unique');
        });
        Schema::dropIfExists('module_promotion');
    }
};