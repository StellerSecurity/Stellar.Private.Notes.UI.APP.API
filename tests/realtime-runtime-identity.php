<?php
namespace Illuminate\Http\Client {
    class ConnectionException extends \RuntimeException {}
    class RequestException extends \RuntimeException {
        public function __construct(public object $response) { parent::__construct('synthetic credential must never be logged'); }
    }
}
namespace Illuminate\Support\Facades {
    class Log {
        public static array $entries = [];
        public static bool $fail = false;
        public static function warning($message, $context) {
            if (self::$fail) throw new \RuntimeException('Synthetic logger failure');
            self::$entries[] = [$message, $context];
        }
    }
    class Http {
        public static array $gets = [], $posts = [];
        public static ?\Throwable $identityFailure = null, $serviceFailure = null;
        public static function withoutRedirecting() { return new \RealtimeRequest; }
    }
}
namespace App\Services {
    function getenv($name) { return $GLOBALS['runtimeIdentity'][$name] ?? false; }
    function time() { return 120; }
}
namespace {
    use Illuminate\Support\Facades\Http;
    use Illuminate\Support\Facades\Log;
    $settings = ['realtime.enabled'=>true, 'realtime.endpoint'=>'https://test.webpubsub.azure.com',
        'realtime.scope_key'=>'synthetic-scope', 'realtime.identity_endpoint'=>'http://stale.invalid/token',
        'realtime.identity_header'=>'stale-synthetic-header'];
    $runtimeIdentity = ['IDENTITY_ENDPOINT'=>'http://127.0.0.1:10001/token', 'IDENTITY_HEADER'=>'current-synthetic-header'];
    function config($key) { return $GLOBALS['settings'][$key] ?? null; }
    function check($value, $label) { if (!$value) throw new \RuntimeException($label); echo "PASS: $label\n"; }
    class RealtimeRequest {
        private array $headers = [];
        public function connectTimeout($value) { return $this; }
        public function timeout($value) { return $this; }
        public function withHeaders($headers) { $this->headers = $headers; return $this; }
        public function withToken($token) { check($token === 'synthetic-managed-token', 'uses managed identity bearer token'); return $this; }
        public function withBody($body, $type) { check($body === '{"type":"notes.changed"}', 'publish still carries only a change hint'); return $this; }
        public function get($endpoint, $query) {
            Http::$gets[] = [$endpoint, $this->headers];
            check($endpoint === $GLOBALS['runtimeIdentity']['IDENTITY_ENDPOINT'], 'cached endpoint cannot override current container endpoint');
            check(($this->headers['X-IDENTITY-HEADER'] ?? null) === $GLOBALS['runtimeIdentity']['IDENTITY_HEADER'], 'cached header cannot override current container header');
            if (Http::$identityFailure) throw Http::$identityFailure;
            return new RealtimeResponse(['access_token'=>'synthetic-managed-token']);
        }
        public function post($url) {
            Http::$posts[] = $url;
            if (Http::$serviceFailure) throw Http::$serviceFailure;
            return new RealtimeResponse(['token'=>'synthetic-client-grant']);
        }
    }
    class RealtimeResponse {
        public function __construct(private array $data = [], private int $statusCode = 200) {}
        public function throw() { return $this; }
        public function json() { return $this->data; }
        public function status() { return $this->statusCode; }
    }
    require __DIR__.'/../app/Services/NotesRealtimeService.php';
    $service = new \App\Services\NotesRealtimeService;
    $grant = $service->negotiate('11');
    check($grant['enabled'] === true && $grant['expires_at'] === 150000, 'existing short-lived grant response is preserved');
    $runtimeIdentity = ['IDENTITY_ENDPOINT'=>'http://127.0.0.1:10002/token', 'IDENTITY_HEADER'=>'rotated-synthetic-header'];
    $service->negotiate('11');
    check(count(Http::$gets) === 2 && Http::$gets[0] !== Http::$gets[1], 'runtime credential rotation is honored without clearing Laravel config');
    Http::$identityFailure = new \Illuminate\Http\Client\RequestException(new RealtimeResponse([], 429));
    try { $service->negotiate('11'); throw new \LogicException('Expected failure'); }
    catch (\RuntimeException $error) { check($error->getMessage() === 'Realtime unavailable', 'identity errors are redacted'); }
    check(Log::$entries[array_key_last(Log::$entries)][1] === ['upstream'=>'managed_identity', 'kind'=>'http', 'status'=>429], 'diagnostics distinguish managed identity failure and status');
    Http::$identityFailure = null;
    Http::$serviceFailure = new \Illuminate\Http\Client\RequestException(new RealtimeResponse([], 503));
    try { $service->negotiate('11'); throw new \LogicException('Expected failure'); }
    catch (\RuntimeException $error) { check($error->getMessage() === 'Realtime unavailable', 'grant errors are redacted'); }
    check(Log::$entries[array_key_last(Log::$entries)][1]['upstream'] === 'negotiate', 'diagnostics distinguish grant service failure');
    Http::$serviceFailure = new \Illuminate\Http\Client\ConnectionException('synthetic secret URL must never be logged');
    $service->changed('11');
    check(Log::$entries[array_key_last(Log::$entries)][1]['upstream'] === 'publish', 'publish failure is recorded without failing a note mutation');
    Log::$fail = true;
    $service->changed('11');
    check(true, 'logger failure cannot fail a successful note mutation');
    Log::$fail = false; Http::$serviceFailure = null;
    $runtimeIdentity = [];
    $before = count(Http::$posts);
    try { $service->negotiate('11'); throw new \LogicException('Expected failure'); }
    catch (\RuntimeException $error) { check($error->getMessage() === 'Realtime unavailable', 'missing runtime credentials fail closed'); }
    check(count(Http::$posts) === $before, 'stale cached credentials are never used as fallback');
    $settings['realtime.enabled'] = false;
    check($service->negotiate('11') === ['enabled'=>false], 'disabled realtime retains the existing polling contract');
    $logged = json_encode(Log::$entries);
    foreach (['synthetic credential', 'synthetic secret', 'stale-synthetic', 'current-synthetic', 'rotated-synthetic', 'synthetic-managed-token', 'synthetic-client-grant', 'http://'] as $secret) {
        check(!str_contains($logged, $secret), 'diagnostics exclude synthetic credential and URL marker');
    }
    check(!str_contains(file_get_contents(__DIR__.'/../config/realtime.php'), 'IDENTITY_'), 'container identity credentials are excluded from Laravel config cache');
}
