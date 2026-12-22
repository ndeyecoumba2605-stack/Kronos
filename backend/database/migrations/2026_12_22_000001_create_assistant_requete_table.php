<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Journal minimal : qui, quel type de demande, avec ou sans IA. Le texte des questions n'est pas conservé.
        Schema::create('assistant_requete', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->constrained('utilisateur')->cascadeOnDelete();
            $table->string('intention', 20);
            $table->string('source', 10);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['utilisateur_id', 'created_at']);
            $table->index(['source', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_requete');
    }
};