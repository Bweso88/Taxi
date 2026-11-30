<?php

namespace App\Modules\Core\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Envoi de notifications push par l'API HTTP v1 de Firebase Cloud Messaging.
 *
 * Authentification par compte de service Google (JWT signé RS256 échangé contre un jeton OAuth2,
 * mis en cache 50 minutes). Configuration : FIREBASE_PROJECT_ID, FIREBASE_CLIENT_EMAIL et
 * FIREBASE_PRIVATE_KEY (ou FIREBASE_CREDENTIALS : contenu JSON du compte de service, brut ou base64).
 * Sans configuration, le push est simplement désactivé.
 */
class FcmClient
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** Résultat d'un envoi : sent, invalid (jeton à supprimer) ou failed. */
    public function send(string $deviceToken, string $title, ?string $body, array $data = []): string
    {
        $credentials = $this->credentials();
        if (! $credentials) {
            return 'failed';
        }

        $response = Http::withToken($this->accessToken($credentials))
            ->acceptJson()
            ->post("https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send", [
                'message' => [
                    'token' => $deviceToken,
                    'notification' => array_filter(['title' => $title, 'body' => $body]),
                    'data' => array_map('strval', $data),
                    'android' => ['priority' => 'high', 'notification' => ['sound' => 'default']],
                    'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
                ],
            ]);

        if ($response->successful()) {
            return 'sent';
        }
        $status = $response->json('error.status');
        if ($response->status() === 404 || in_array($status, ['NOT_FOUND', 'UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            return 'invalid';
        }
        Log::warning('Envoi push FCM refusé', ['status' => $response->status(), 'error' => $response->json('error.message')]);

        return 'failed';
    }

    public function isConfigured(): bool
    {
        return $this->credentials() !== null;
    }

    /** @return array{project_id: string, client_email: string, private_key: string}|null */
    public function credentials(): ?array
    {
        $json = config('services.firebase.credentials');
        if ($json) {
            $decoded = json_decode($json, true) ?? json_decode(base64_decode($json, true) ?: '', true);
            if (is_array($decoded) && isset($decoded['project_id'], $decoded['client_email'], $decoded['private_key'])) {
                return ['project_id' => $decoded['project_id'], 'client_email' => $decoded['client_email'], 'private_key' => $decoded['private_key']];
            }
        }

        $projectId = config('services.firebase.project_id');
        $email = config('services.firebase.client_email');
        $key = config('services.firebase.private_key');
        if (! $projectId || ! $email || ! $key) {
            return null;
        }

        // La clé est souvent collée avec des « \n » littéraux (copiée depuis le fichier JSON).
        return ['project_id' => $projectId, 'client_email' => $email, 'private_key' => str_replace('\n', "\n", $key)];
    }

    private function accessToken(array $credentials): string
    {
        return Cache::remember('fcm.access_token.'.md5($credentials['client_email']), now()->addMinutes(50), function () use ($credentials) {
            $now = time();
            $segments = [
                $this->base64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                $this->base64url(json_encode([
                    'iss' => $credentials['client_email'],
                    'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                    'aud' => self::TOKEN_URL,
                    'iat' => $now,
                    'exp' => $now + 3600,
                ])),
            ];
            if (! openssl_sign(implode('.', $segments), $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Clé privée Firebase invalide (FIREBASE_PRIVATE_KEY).');
            }
            $jwt = implode('.', [...$segments, $this->base64url($signature)]);

            $response = Http::asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ])->throw();

            return $response->json('access_token');
        });
    }

    private function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
