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

    /** @return array{ok: bool, texte?: string, raison?: string, detail?: string} */
    public static function generer(string $consignes, string $contexte, string $question, ?string $modele = null, ?int $timeout = null): array
    {
        $modele ??= config('services.gemini.model');
        $debut = microtime(true);
        $duree = fn () => (int) round((microtime(true) - $debut) * 1000);

        try {
            $reponse = Http::timeout($timeout ?? (int) config('services.gemini.timeout'))
                ->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->acceptJson()
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$modele}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $consignes]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $contexte."\n\nQuestion de l'utilisateur :\n".$question]]]],
                    // Marge large : les modèles « à réflexion » comptent leur réflexion dans cette limite.
                    'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 2048],
                ]);
        } catch (\Throwable $e) {
            Log::warning('Gemini injoignable : '.get_class($e));

            return ['ok' => false, 'raison' => 'INJOIGNABLE', 'detail' => self::detail($e->getMessage()), 'duree_ms' => $duree()];
        }

        if ($reponse->status() === 429) {
            return ['ok' => false, 'raison' => 'LIMITE', 'detail' => self::detail('HTTP 429 : '.$reponse->json('error.message', 'quota dépassé')), 'duree_ms' => $duree()];
        }
        if (! $reponse->successful()) {
            // Ni la question ni la clé ne sont écrites dans les journaux.
            Log::warning('Gemini a répondu '.$reponse->status().' (modèle '.$modele.').');

            return [
                'ok' => false,
                'raison' => in_array($reponse->status(), [400, 401, 403, 404], true) ? 'CONFIGURATION' : 'INDISPONIBLE',
                'detail' => self::detail('HTTP '.$reponse->status().' (modèle '.$modele.') : '.$reponse->json('error.message', 'sans message')),
                'duree_ms' => $duree(),
            ];
        }

        $texte = collect($reponse->json('candidates.0.content.parts', []))->pluck('text')->filter()->implode('');
        $texte = trim($texte);

        return $texte === ''
            ? ['ok' => false, 'raison' => 'VIDE', 'detail' => 'Réponse vide ou bloquée par les filtres de sécurité de Gemini.', 'duree_ms' => $duree()]
            : ['ok' => true, 'texte' => $texte, 'duree_ms' => $duree()];
    }

    /** Modèles de la clé qui savent répondre (generateContent), pour choisir GEMINI_MODEL. */
    public static function modeles(): array
    {
        try {
            $r = Http::timeout((int) config('services.gemini.timeout'))
                ->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
                ->acceptJson()->get('https://generativelanguage.googleapis.com/v1beta/models', ['pageSize' => 200]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'detail' => self::detail($e->getMessage())];
        }
        if (! $r->successful()) {
            return ['ok' => false, 'detail' => self::detail('HTTP '.$r->status().' : '.$r->json('error.message', 'sans message'))];
        }

        return ['ok' => true, 'modeles' => collect($r->json('models', []))
            ->filter(fn ($m) => in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true))
            ->map(fn ($m) => preg_replace('#^models/#', '', $m['name']))->values()->all()];
    }

    /** Message technique court, avec un indice pour les causes les plus fréquentes. Ne contient jamais la clé. */
    public static function detail(string $message): string
    {
        $message = mb_substr(str_replace((string) config('services.gemini.key'), '***', trim($message)), 0, 300);
        $indice = match (true) {
            (bool) preg_match('/cURL error 60|SSL certificate/i', $message) => ' Indice : PHP ne trouve pas les certificats SSL. Téléchargez cacert.pem (curl.se/ca/cacert.pem) et renseignez curl.cainfo dans php.ini.',
            (bool) preg_match('/cURL error 28|timed out/i', $message) => ' Indice : le modèle met trop de temps à répondre. Choisissez un modèle plus rapide (par exemple GEMINI_MODEL=gemini-flash-lite-latest) ou augmentez GEMINI_TIMEOUT ; « php artisan assistant:diagnostic » compare les modèles.',
            (bool) preg_match('/cURL error (6|7)|Could not resolve|Connection refused/i', $message) => ' Indice : le serveur n’atteint pas internet (connexion, pare-feu ou proxy).',
            (bool) preg_match('/API key|API_KEY|PERMISSION_DENIED|401|403/i', $message) => ' Indice : vérifiez GEMINI_API_KEY.',
            (bool) preg_match('/not found|NOT_FOUND|404/i', $message) => ' Indice : le modèle GEMINI_MODEL n’existe pas pour cette clé ; lancez « php artisan assistant:diagnostic » pour voir les modèles disponibles.',
            default => '',
        };

        return $message.$indice;
    }
}