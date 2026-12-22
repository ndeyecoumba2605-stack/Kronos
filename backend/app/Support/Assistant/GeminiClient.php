<?php

namespace App\Support\Assistant;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Appel de l'API Gemini, uniquement depuis le serveur. */
class GeminiClient
{
    public static function configure(): bool
    {
        return (string) config('services.gemini.key') !== '';
    }

    /** @return array{ok: bool, texte?: string, raison?: string} */
    public static function generer(string $consignes, string $contexte, string $question): array
    {
        $modele = config('services.gemini.model');

        try {
            $reponse = Http::timeout((int) config('services.gemini.timeout'))
                ->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->acceptJson()
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$modele}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $consignes]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $contexte."\n\nQuestion de l'utilisateur :\n".$question]]]],
                    'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 600],
                ]);
        } catch (\Throwable $e) {
            Log::warning('Gemini injoignable : '.get_class($e));

            return ['ok' => false, 'raison' => 'INJOIGNABLE'];
        }

        if ($reponse->status() === 429) {
            return ['ok' => false, 'raison' => 'LIMITE'];
        }
        if (! $reponse->successful()) {
            // Ni la question ni la clé ne sont écrites dans les journaux.
            Log::warning('Gemini a répondu '.$reponse->status().' (modèle '.$modele.').');

            return ['ok' => false, 'raison' => in_array($reponse->status(), [400, 401, 403, 404], true) ? 'CONFIGURATION' : 'INDISPONIBLE'];
        }

        $texte = collect($reponse->json('candidates.0.content.parts', []))->pluck('text')->filter()->implode('');
        $texte = trim($texte);

        return $texte === '' ? ['ok' => false, 'raison' => 'VIDE'] : ['ok' => true, 'texte' => $texte];
    }
}