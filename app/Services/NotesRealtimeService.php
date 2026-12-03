<?php
namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/** Optional hints only. Never carries note content, IDs or app authentication tokens. */
class NotesRealtimeService
{
    private const ALLOWED_CUSTOM_ENDPOINTS = [
        'https://stellar-notes-realtime-prod.stellarsecurity.com',
    ];

    public const ADDRESS_TTL_SECONDS = 30;
    public static function channel(string $userId, int $now, string $key): string
    {
        if ($key === '' || !ctype_digit($userId) || (int)$userId < 1) throw new \InvalidArgumentException('Invalid realtime identity');
        // Tokens expiring does not necessarily disconnect an existing WebSocket.
        // Publishing only to this short-lived address bounds access even for a hostile client.
        return hash_hmac('sha256', 'notes-v2:'.intdiv($now, self::ADDRESS_TTL_SECONDS).':'.$userId, $key);
    }
    public function enabled(): bool
    {
        return config('realtime.enabled') === true
            && $this->validEndpoint((string)config('realtime.endpoint'))
            && config('realtime.scope_key') !== '';
    }
    private function validEndpoint(string $endpoint): bool
    {
        return preg_match('~^https://[a-z0-9-]+\.webpubsub\.azure\.com$~D', $endpoint) === 1
            || in_array($endpoint, self::ALLOWED_CUSTOM_ENDPOINTS, true);
    }
    private function identityToken(): string
    {
        try {
            // Azure rotates these per-container values independently of Laravel's config cache.
            $endpoint = getenv('IDENTITY_ENDPOINT');
            $header = getenv('IDENTITY_HEADER');
            if (!is_string($endpoint) || $endpoint === '' || !is_string($header) || $header === '') {
                throw new \RuntimeException('Managed identity unavailable');
            }
            $result = Http::withoutRedirecting()->connectTimeout(1)->timeout(3)
                ->withHeaders(['X-IDENTITY-HEADER' => $header])->get($endpoint, [
                    'resource' => 'https://webpubsub.azure.com', 'api-version' => '2019-08-01',
                ])->throw()->json();
            if (!is_string($result['access_token'] ?? null) || $result['access_token'] === '') {
                throw new \RuntimeException('Managed identity unavailable');
            }
            return $result['access_token'];
        } catch (\Throwable $error) {
            $this->failed('managed_identity', $error);
            throw new \RuntimeException('Realtime unavailable');
        }
    }
    private function failed(string $upstream, \Throwable $error): void
    {
        try {
            Log::warning('Notes realtime upstream failure', [
                'upstream' => $upstream,
                'kind' => $error instanceof RequestException ? 'http' : ($error instanceof ConnectionException ? 'connection' : 'configuration_or_response'),
                'status' => $error instanceof RequestException ? $error->response->status() : null,
            ]);
        } catch (\Throwable) {
        }
    }
    private function request()
    {
        return Http::withoutRedirecting()->connectTimeout(1)->timeout(3)->withToken($this->identityToken());
    }
    public function negotiate(string $userId): array
    {
        if (!$this->enabled()) return ['enabled' => false];
        $now = time();
        $expires = (intdiv($now, self::ADDRESS_TTL_SECONDS) + 1) * self::ADDRESS_TTL_SECONDS;
        // Avoid issuing a grant that expires during network transit.
        if ($expires - $now < 5) return ['enabled' => false, 'retry_after_ms' => 5000];
        $endpoint = config('realtime.endpoint');
        $channel = self::channel($userId, $now, config('realtime.scope_key'));
        $url = $endpoint.'/api/hubs/notes/:generateToken?'.http_build_query([
            'api-version' => '2024-01-01', 'userId' => $channel, 'minutesToExpire' => 1,
        ]);
        // No roles or groups: clients cannot subscribe to others or publish to clients.
        $request = $this->request();
        try {
            $result = $request->post($url)->throw()->json();
            if (!is_string($result['token'] ?? null) || $result['token'] === '') throw new \RuntimeException('Realtime unavailable');
        } catch (\Throwable $error) {
            $this->failed('negotiate', $error);
            throw new \RuntimeException('Realtime unavailable');
        }
        return ['enabled' => true, 'expires_at' => $expires * 1000,
            'url' => str_replace('https://', 'wss://', $endpoint).'/client/hubs/notes?access_token='.rawurlencode($result['token'])];
    }
    public function changed(string $userId): void
    {
        if (!$this->enabled()) return;
        try {
            $channel = self::channel($userId, time(), config('realtime.scope_key'));
            $this->request()->withBody('{"type":"notes.changed"}', 'application/json')
                ->post(config('realtime.endpoint').'/api/hubs/notes/users/'.$channel.'/:send?api-version=2024-01-01')->throw();
        } catch (\Throwable $error) {
            $this->failed('publish', $error);
        }
    }
}
