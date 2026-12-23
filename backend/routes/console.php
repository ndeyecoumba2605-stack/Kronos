<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('propositions:expirer', function () {
    $this->info(\App\Support\Api\PropositionAutomatique::expirer().' proposition(s) expirée(s).');
})->purpose('Annule les séances proposées restées sans réponse');

\Illuminate\Support\Facades\Schedule::command('propositions:expirer')->hourly();

Artisan::command('assistant:diagnostic', function () {
    $this->info('Modèle configuré (GEMINI_MODEL) : '.config('services.gemini.model'));
    if (! \App\Support\Assistant\GeminiClient::configure()) {
        $this->error('GEMINI_API_KEY est absente : ajoutez-la dans backend/.env puis lancez « php artisan config:clear ».');

        return 1;
    }

    $liste = \App\Support\Assistant\GeminiClient::modeles();
    if (! $liste['ok']) {
        $this->error('Liste des modèles impossible : '.$liste['detail']);

        return 1;
    }
    $this->info('Modèles disponibles pour cette clé :');
    foreach ($liste['modeles'] as $modele) {
        $this->line(" - $modele");
    }
    if (! in_array(config('services.gemini.model'), $liste['modeles'], true)) {
        $this->warn('Le modèle configuré ne figure pas dans cette liste : choisissez-en un et modifiez GEMINI_MODEL dans .env.');
    }

    $essai = \App\Support\Assistant\GeminiClient::generer('Réponds par un seul mot.', 'DONNÉES : aucune', 'Dis bonjour.');
    if (! $essai['ok']) {
        $this->error('Essai de réponse échoué : '.($essai['detail'] ?? $essai['raison']));

        return 1;
    }
    $this->info('Essai de réponse réussi : '.$essai['texte']);

    return 0;
})->purpose('Vérifie la clé Gemini, liste les modèles disponibles et teste une réponse');