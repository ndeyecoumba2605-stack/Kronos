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

    $secondes = fn (array $r) => number_format(($r['duree_ms'] ?? 0) / 1000, 1, ',', '').' s';
    $courant = config('services.gemini.model');
    $essai = \App\Support\Assistant\GeminiClient::generer('Réponds par un seul mot.', 'DONNÉES : aucune', 'Dis bonjour.');
    if ($essai['ok']) {
        $this->info('Essai de réponse réussi : '.$essai['texte'].' ('.$secondes($essai).', modèle '.$courant.')');
    } else {
        $this->error('Essai de réponse échoué avec '.$courant.' ('.$secondes($essai).') : '.($essai['detail'] ?? $essai['raison']));
    }

    // Modèle lent ou en échec : on compare quelques modèles rapides et économiques.
    if (! $essai['ok'] || ($essai['duree_ms'] ?? 0) > 8000) {
        $this->newLine();
        $this->info('Comparaison de modèles rapides (20 s au plus chacun) :');
        $resultats = [];
        $candidats = array_values(array_filter(
            ['gemini-flash-lite-latest', 'gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-2.5-flash-lite', 'gemini-flash-latest', 'gemini-2.5-flash'],
            fn ($m) => $m !== $courant && in_array($m, $liste['modeles'], true)
        ));
        foreach ($candidats as $modele) {
            $r = \App\Support\Assistant\GeminiClient::generer('Réponds par un seul mot.', 'DONNÉES : aucune', 'Dis bonjour.', $modele, 20);
            if ($r['ok']) {
                $resultats[$modele] = $r['duree_ms'];
                $this->line(" - $modele : réussi en ".$secondes($r));
            } else {
                $this->line(" - $modele : échec (".$secondes($r).')');
            }
        }
        if ($resultats !== []) {
            asort($resultats);
            $this->info('Le plus rapide : '.array_key_first($resultats).'. Dans backend/.env, écrivez GEMINI_MODEL='.array_key_first($resultats).' puis lancez « php artisan config:clear ».');

            return 0;
        }

        return 1;
    }

    return 0;
})->purpose('Vérifie la clé Gemini, liste les modèles disponibles et teste une réponse');