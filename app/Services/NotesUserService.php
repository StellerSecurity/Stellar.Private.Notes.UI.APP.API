<?php
namespace App\Services;

use Illuminate\Http\Client\Response;
use StellarSecurity\UserApiLaravel\UserService;

class NotesUserService extends UserService
{
    public function logoutWithRetries(string $operation, #[\SensitiveParameter] array $body): array
    {
        $valid = match ($operation) {
            'logout' => array_keys($body) === ['token'] && is_string($body['token'])
                && strlen($body['token']) <= 256 && preg_match('/^[1-9][0-9]*\|[A-Za-z0-9]{40}$/D', $body['token']),
            'logout-refresh' => array_keys($body) === ['refreshToken'] && is_string($body['refreshToken'])
                && preg_match('/^[a-f0-9]{32}\.[A-Za-z0-9_-]{43}$/D', $body['refreshToken']),
            default => false,
        };
        if (! $valid) throw new \InvalidArgumentException();

        // Revocation is idempotent. Bound all three attempts below the mobile
        // request timeout, and never follow a redirect carrying credentials.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $response = $this->sessionClient()->connectTimeout(2)->timeout(3)
                    ->post($this->baseUrl.'v2/auth/'.$operation, $body);
                if ($response->successful() && strlen($response->body()) <= 65536
                    && $response->json('revoked') === true) {
                    return ['revoked' => true, 'localLogoutAllowed' => true];
                }
            } catch (\Illuminate\Http\Client\ConnectionException) {
                // No credential or transport exception details leave this boundary.
            }
        }

        // Ending local access must not depend on a remote service being online.
        // This is deliberately NOT a claim that remote credentials were revoked.
        // No note write or authentication decision uses this acknowledgement.
        return ['revoked' => false, 'localLogoutAllowed' => true];
    }

    public function renewableOpaqueSession(string $operation, #[\SensitiveParameter] array $body): Response
    {
        if (!in_array($operation, ['finish-renewable', 'refresh', 'logout-refresh'], true)) throw new \InvalidArgumentException();
        // Client supplies a durable request ID for refresh retries. Never retry
        // fresh login completion automatically or log credential payloads.
        return $this->sessionClient()->post($this->baseUrl.'v2/auth/'.$operation, $body);
    }

    protected function client()
    {
        return parent::client()->connectTimeout(5)->timeout(15);
    }

    public function token(string $token): Response
    {
        if (config('identity.enabled') === true) {
            return $this->identityToken($token);
        }

        // The token is one URL path segment, never a URL or query supplied by a client.
        $response = parent::token(rawurlencode($token));
        if ($response->successful() && isset($response->object()->token)) {
            $abilities = $response->json('token.abilities');
            // Older User API responses omit abilities. Preserve that successful
            // introspection contract without forcing existing Notes users to log in.
            // Explicit scoped/malformed abilities must not grant Notes authority.
            if (property_exists($response->object()->token, 'abilities')
                && (!is_array($abilities) || !in_array('*', $abilities, true))) {
                return new Response(new \GuzzleHttp\Psr7\Response(401,
                    ['Content-Type' => 'application/json'], '{"response_code":401}'));
            }
        }
        return $response;
    }

    private function identityToken(#[\SensitiveParameter] string $token): Response
    {
        $response = parent::resolveToken($token);
        if (! $response->successful()) {
            return $response;
        }

        $claims = $response->json();
        $valid = is_array($claims);
        if (! is_array($claims)) $claims = [];
        foreach (['accountId', 'tokenId'] as $key) {
            $valid = $valid && is_string($claims[$key] ?? null) && preg_match('/^[1-9][0-9]{0,19}$/D', $claims[$key]);
        }
        $abilities = $claims['abilities'] ?? null;
        if (($claims['authVersion'] ?? null) === 2) {
            $expiry = is_string($claims['expiresAt'] ?? null)
                ? \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $claims['expiresAt'], new \DateTimeZone('UTC')) : false;
            $valid = $valid && $abilities === ['identity:session'] && $expiry
                && \DateTimeImmutable::getLastErrors() === false && $expiry->getTimestamp() > time();
        } else {
            $valid = $valid && ($claims['authVersion'] ?? null) === 1 && is_array($abilities) && in_array('*', $abilities, true);
        }
        if (! $valid) {
            return new Response(new \GuzzleHttp\Psr7\Response(401, ['Content-Type' => 'application/json'], '{"response_code":401}'));
        }

        return new Response(new \GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], json_encode([
            'response_code' => 200,
            'token' => ['id' => $claims['tokenId'], 'tokenable_id' => $claims['accountId'], 'abilities' => $abilities],
        ], JSON_THROW_ON_ERROR)));
    }

    public function patch(array $data): Response
    {
        // Preserve key-conflict status so old clients cannot mistake it for success.
        return $this->client()->retry(1, 0, null, false)->patch(
            $this->baseUrl . 'v1/usercontroller/patch', $data
        );
    }

    public function deleteAccountForSession(string $token, string $currentPassword): Response
    {
        // Current User API derives the owner from access_token and prohibits user_id.
        // A destructive mutation must not be automatically retried by the SDK.
        return $this->client()->retry(1, 0, null, false)->post(
            $this->baseUrl . 'v1/usercontroller/deleteuser',
            ['access_token' => $token, 'current_password' => $currentPassword]
        );
    }
}
