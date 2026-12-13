<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Social;

use Closure;
use PDO;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Maintains a single LinkedIn application grant for the site's organization.
 * Mantém uma única autorização do aplicativo LinkedIn para a organização do site.
 *
 * The web route is responsible for admin authentication and consuming session-bound OAuth state.
 * A rota web é responsável por autenticar o administrador e consumir o estado OAuth vinculado à sessão.
 */
final class LinkedInOAuth
{
    private const AUTHORIZE = 'https://www.linkedin.com/oauth/v2/authorization';
    private const TOKEN = 'https://www.linkedin.com/oauth/v2/accessToken';
    private const SCOPE = 'w_organization_social r_organization_social';
    private const EXPIRING = 7 * 86400;
    private const CIPHER = 'aes-256-gcm';

    private readonly Closure $request;
    private readonly Closure $clock;

    public function __construct(
        private readonly PDO $db,
        #[SensitiveParameter] private readonly array $env,
        ?Closure $request = null,
        ?Closure $clock = null,
    ) {
        $this->request = $request ?? self::post(...);
        $this->clock = $clock ?? time(...);
    }

    public function enabled(): bool
    {
        // Accept explicit enabled values only; a missing flag or typo never enables it.
        // Aceita apenas valores explícitos de ativação; flag ausente ou com erro nunca habilita.
        return in_array(strtolower(trim((string) ($this->env['LI_ENABLED'] ?? ''))), ['1', 'true'], true);
    }

    public function authorizationUrl(string $state): string
    {
        $this->requireReady();
        if ($state === '' || strlen($state) > 512) {
            throw new RuntimeException('LinkedIn OAuth state is missing or malformed.');
        }

        return self::AUTHORIZE.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->env['LI_CLIENT_ID'],
            'redirect_uri' => $this->env['LI_REDIRECT_URI'],
            'state' => $state,
            'scope' => self::SCOPE,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(#[SensitiveParameter] string $code): void
    {
        $this->requireReady();
        if ($code === '' || strlen($code) > 8192 || preg_match('/[\x00-\x20\x7f]/', $code)) {
            throw new RuntimeException('LinkedIn authorization code is missing or malformed.');
        }

        $payload = $this->grant([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->env['LI_REDIRECT_URI'],
        ]);
        $this->save($payload);
    }

    /** The publication worker can renew early; the editorial status page never calls LinkedIn.
     * O publicador pode renovar com antecedência; a página de status editorial nunca chama o LinkedIn.
     */
    public function accessToken(): ?string
    {
        if (!$this->enabled() || !$this->configured()) {
            return null;
        }
        $loaded = $this->load();
        if ($loaded === null) {
            return null;
        }
        $payload = $loaded['payload'];
        $now = ($this->clock)();
        if ($payload['expires_at'] - $now <= self::EXPIRING && $this->canRefresh($payload, $now)) {
            try {
                $new = $this->grant([
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $payload['refresh_token'],
                ], $payload);
                // A stale worker must not overwrite a grant reconnected by an administrator.
                // Um processo com dados antigos não deve sobrescrever uma reconexão do administrador.
                $payload = $this->save($new, $loaded['encrypted']) ? $new : ($this->load()['payload'] ?? []);
            } catch (RuntimeException) {
                // The older access token can still work until expiry when early renewal fails.
                // O token anterior ainda pode funcionar até o vencimento se a renovação antecipada falhar.
            }
        }

        return ($payload['expires_at'] ?? 0) > ($this->clock)() ? $payload['access_token'] : null;
    }

    /** @return array{status: string, expires_at: ?int, expiring: bool, refresh_available: bool} */
    public function status(): array
    {
        $status = [
            'status' => 'pending_approval', 'expires_at' => null, 'expiring' => false, 'refresh_available' => false,
        ];
        if (!$this->enabled()) {
            return $status;
        }
        if (!$this->configured()) {
            return array_replace($status, ['status' => 'not_configured']);
        }
        try {
            $loaded = $this->load();
        } catch (RuntimeException) {
            return array_replace($status, ['status' => 'invalid_storage']);
        }
        if ($loaded === null) {
            return array_replace($status, ['status' => 'not_connected']);
        }
        $payload = $loaded['payload'];
        $now = ($this->clock)();
        return [
            'status' => $payload['expires_at'] > $now ? 'connected' : 'expired',
            'expires_at' => $payload['expires_at'],
            'expiring' => $payload['expires_at'] - $now <= self::EXPIRING,
            'refresh_available' => $this->canRefresh($payload, $now),
        ];
    }

    private function requireReady(): void
    {
        if (!$this->enabled() || !$this->configured()) {
            throw new RuntimeException('LinkedIn OAuth is disabled or not configured.');
        }
    }

    private function configured(): bool
    {
        $uri = parse_url((string) ($this->env['LI_REDIRECT_URI'] ?? ''));
        return is_array($uri)
            && ($uri['scheme'] ?? '') === 'https'
            && ($uri['host'] ?? '') !== ''
            && ($uri['path'] ?? '') === '/linkedin/callback'
            && !isset($uri['user']) && !isset($uri['pass']) && !isset($uri['fragment']) && !isset($uri['query'])
            && filter_var($this->env['LI_REDIRECT_URI'] ?? '', FILTER_VALIDATE_URL) !== false
            && preg_match('/\A[A-Za-z0-9]+\z/', (string) ($this->env['LI_CLIENT_ID'] ?? '')) === 1
            && (string) ($this->env['LI_CLIENT_SECRET'] ?? '') !== ''
            && $this->key() !== null
            && function_exists('openssl_encrypt') && function_exists('openssl_decrypt');
    }

    private function key(): ?string
    {
        $raw = base64_decode((string) ($this->env['SOCIAL_TOKEN_KEY'] ?? ''), true);
        return $raw !== false && strlen($raw) === 32 ? $raw : null;
    }

    private function context(): string
    {
        // Authenticated context prohibits reusing a ciphertext after changing app or callback.
        // O contexto autenticado impede reutilizar o texto cifrado após trocar de app ou callback.
        return 'usinadocs:linkedin:oauth:v1:'.$this->env['LI_CLIENT_ID'].'|'.$this->env['LI_REDIRECT_URI'];
    }

    private function canRefresh(#[SensitiveParameter] array $payload, int $now): bool
    {
        return ($payload['refresh_token'] ?? null) !== null
            && (($payload['refresh_expires_at'] ?? null) === null || $payload['refresh_expires_at'] > $now);
    }

    private function grant(#[SensitiveParameter] array $fields, #[SensitiveParameter] array $previous = []): array
    {
        try {
            $result = ($this->request)(self::TOKEN, $fields + [
                'client_id' => $this->env['LI_CLIENT_ID'],
                'client_secret' => $this->env['LI_CLIENT_SECRET'],
            ]);
        } catch (Throwable) {
            // Provider payloads and transport exceptions may contain secrets; never propagate them.
            // Respostas do provedor e exceções do transporte podem conter segredos; nunca as propague.
            throw new RuntimeException('LinkedIn OAuth token exchange failed.');
        }
        if (!is_array($result) || !self::isToken($result['access_token'] ?? null)) {
            throw new RuntimeException('LinkedIn OAuth returned an invalid access token.');
        }

        if (array_key_exists('scope', $result)) {
            $granted = is_string($result['scope']) ? preg_split('/[\s,]+/', $result['scope'], -1, PREG_SPLIT_NO_EMPTY) : [];
            if (array_diff(explode(' ', self::SCOPE), $granted ?: []) !== []) {
                throw new RuntimeException('LinkedIn did not grant the requested organization scopes.');
            }
        }

        $now = ($this->clock)();
        $refresh = $result['refresh_token'] ?? $previous['refresh_token'] ?? null;
        if ($refresh !== null && !self::isToken($refresh)) {
            throw new RuntimeException('LinkedIn OAuth returned an invalid refresh token.');
        }
        // LinkedIn renewals can omit unchanged refresh metadata; do not extend the old deadline.
        // A renovação pode omitir dados de refresh sem alteração; não prorrogue a validade anterior.
        return [
            'access_token' => $result['access_token'],
            'expires_at' => $now + self::ttl($result['expires_in'] ?? null),
            'refresh_token' => $refresh,
            'refresh_expires_at' => $refresh === null ? null : (
                isset($result['refresh_token_expires_in'])
                    ? $now + self::ttl($result['refresh_token_expires_in'])
                    : ($previous['refresh_expires_at'] ?? null)
            ),
        ];
    }

    private static function ttl(mixed $ttl): int
    {
        $seconds = filter_var($ttl, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 366 * 86400]]);
        if ($seconds === false) {
            throw new RuntimeException('LinkedIn OAuth returned a missing or invalid expiration.');
        }
        return $seconds;
    }

    private static function isToken(#[SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 16384 && preg_match('/\A[!-~]+\z/', $value) === 1;
    }

    private function load(): ?array
    {
        $record = $this->db->query("SELECT encrypted_token, expires_at FROM social_oauth_tokens WHERE network = 'linkedin'")
            ->fetch(PDO::FETCH_ASSOC);
        if ($record === false) {
            return null;
        }
        $encoded = $record['encrypted_token'];
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) <= 28) {
            throw new RuntimeException('LinkedIn OAuth token storage is malformed.');
        }
        $json = openssl_decrypt(substr($raw, 28), self::CIPHER, $this->key() ?? '', OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $this->context());
        $payload = $json === false ? null : json_decode($json, true);
        if (!is_array($payload)
            || !self::isToken($payload['access_token'] ?? null)
            || !is_int($payload['expires_at'] ?? null)
            || $payload['expires_at'] !== (int) $record['expires_at']
            || (isset($payload['refresh_token']) && !self::isToken($payload['refresh_token']))
            || (isset($payload['refresh_expires_at']) && !is_int($payload['refresh_expires_at']))) {
            throw new RuntimeException('LinkedIn OAuth token storage could not be authenticated.');
        }
        return ['payload' => $payload, 'encrypted' => $encoded];
    }

    private function save(#[SensitiveParameter] array $payload, ?string $previous = null): bool
    {
        // Each authenticated encryption gets a random nonce and a full 16-byte integrity tag.
        // Cada cifragem autenticada recebe um nonce aleatório e uma tag de integridade de 16 bytes.
        $nonce = random_bytes(12);
        $tag = '';
        $encrypted = openssl_encrypt(json_encode($payload, JSON_THROW_ON_ERROR), self::CIPHER, $this->key() ?? '', OPENSSL_RAW_DATA, $nonce, $tag, $this->context());
        if ($encrypted === false || strlen($tag) !== 16) {
            throw new RuntimeException('Could not encrypt LinkedIn OAuth token.');
        }
        $params = [
            'encrypted' => base64_encode($nonce.$tag.$encrypted),
            'expires' => $payload['expires_at'],
            'updated' => gmdate('Y-m-d\TH:i:s\Z', ($this->clock)()),
        ];
        if ($previous !== null) {
            $sql = "UPDATE social_oauth_tokens SET encrypted_token = :encrypted, expires_at = :expires, updated_at = :updated
                WHERE network = 'linkedin' AND encrypted_token = :previous";
            $params['previous'] = $previous;
        } else {
            $sql = "INSERT INTO social_oauth_tokens(network, encrypted_token, expires_at, updated_at)
                VALUES('linkedin', :encrypted, :expires, :updated)
                ON CONFLICT(network) DO UPDATE SET encrypted_token = excluded.encrypted_token,
                    expires_at = excluded.expires_at, updated_at = excluded.updated_at";
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount() === 1;
    }

    private static function post(string $url, #[SensitiveParameter] array $fields): array
    {
        // Exchange credentials only against LinkedIn's official HTTPS endpoint, never following redirects.
        // Troque credenciais apenas no destino HTTPS oficial do LinkedIn, sem seguir redirecionamentos.
        if ($url !== self::TOKEN || !function_exists('curl_init')) {
            throw new RuntimeException('LinkedIn OAuth transport is unavailable.');
        }
        $handle = curl_init(self::TOKEN);
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($fields, '', '&', PHP_QUERY_RFC3986),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($handle);
        $code = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        $decoded = is_string($body) && $code === 200 ? json_decode($body, true) : null;
        if (!is_array($decoded)) {
            throw new RuntimeException('LinkedIn OAuth authorization was not accepted.');
        }
        return $decoded;
    }
}
