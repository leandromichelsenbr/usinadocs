<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UsinaDocs\Core\Social\LinkedInOAuth;

final class LinkedInOAuthTest extends TestCase
{
    private const NOW = 1800000000;

    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE social_oauth_tokens (
            network TEXT PRIMARY KEY, encrypted_token TEXT NOT NULL, expires_at INTEGER NOT NULL, updated_at TEXT NOT NULL
        )');
        return $db;
    }

    private function env(): array
    {
        return [
            'LI_ENABLED' => 'true',
            'LI_CLIENT_ID' => 'exampleapp',
            'LI_CLIENT_SECRET' => 'test-secret',
            'LI_REDIRECT_URI' => 'https://news.example.com/linkedin/callback',
            'SOCIAL_TOKEN_KEY' => base64_encode(random_bytes(32)),
        ];
    }

    public function testDisabledDoesNotReadStorageOrCallLinkedIn(): void
    {
        // Disabled installations do not even need a token table or complete OAuth credentials.
        // Instalações desativadas não precisam nem da tabela de tokens nem de credenciais OAuth completas.
        $db = new PDO('sqlite::memory:');
        $calls = 0;
        $oauth = new LinkedInOAuth($db, ['LI_ENABLED' => 'false'], static function () use (&$calls): array {
            ++$calls;
            return [];
        });
        self::assertSame('pending_approval', $oauth->status()['status']);
        self::assertNull($oauth->accessToken());
        try {
            $oauth->exchangeCode('synthetic-code');
            self::fail('Expected disabled request to stop locally.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('disabled', $e->getMessage());
        }
        self::assertSame(0, $calls);
    }

    public function testAuthorizeExchangeExpiryWarningAndAuthenticatedStorage(): void
    {
        $env = $this->env();
        $db = $this->database();
        $now = self::NOW;
        $calls = 0;
        $oauth = new LinkedInOAuth(
            $db,
            $env,
            static function (string $url, array $form) use (&$calls, $env): array {
                ++$calls;
                self::assertSame('https://www.linkedin.com/oauth/v2/accessToken', $url);
                self::assertSame([
                    'grant_type' => 'authorization_code',
                    'code' => 'synthetic-code',
                    'redirect_uri' => $env['LI_REDIRECT_URI'],
                    'client_id' => $env['LI_CLIENT_ID'],
                    'client_secret' => $env['LI_CLIENT_SECRET'],
                ], $form);
                return ['access_token' => 'synthetic-bearer', 'expires_in' => 8 * 86400];
            },
            static function () use (&$now): int {
                return $now;
            },
        );

        $url = $oauth->authorizationUrl('random test state');
        self::assertStringStartsWith('https://www.linkedin.com/oauth/v2/authorization?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('w_organization_social r_organization_social', $query['scope']);
        self::assertSame('random test state', $query['state']);
        self::assertArrayNotHasKey('client_secret', $query);
        $oauth->exchangeCode('synthetic-code');
        self::assertSame('synthetic-bearer', $oauth->accessToken());
        self::assertSame('connected', $oauth->status()['status']);
        self::assertFalse($oauth->status()['expiring']);
        $now += 86400;
        self::assertTrue($oauth->status()['expiring']);
        self::assertFalse($oauth->status()['refresh_available']);
        $now += 7 * 86400;
        self::assertSame('expired', $oauth->status()['status']);
        self::assertNull($oauth->accessToken());
        self::assertSame(1, $calls);

        // Ciphertext must not expose the bearer or be reusable in another application's context.
        // O texto cifrado não pode expor o token nem ser reutilizado no contexto de outro aplicativo.
        $encrypted = $db->query('SELECT encrypted_token FROM social_oauth_tokens')->fetchColumn();
        self::assertStringNotContainsString('synthetic-bearer', (string) base64_decode($encrypted, true));
        $changed = new LinkedInOAuth($db, array_replace($env, ['LI_CLIENT_ID' => 'otherapp']));
        self::assertSame('invalid_storage', $changed->status()['status']);
        $db->exec('UPDATE social_oauth_tokens SET expires_at = expires_at + 1');
        self::assertSame('invalid_storage', $oauth->status()['status']);
    }

    public function testRefreshPreservesExistingRefreshTokenWhenProviderOmitsIt(): void
    {
        $now = self::NOW;
        $grants = [];
        $oauth = new LinkedInOAuth(
            $this->database(),
            $this->env(),
            static function (string $url, array $form) use (&$grants): array {
                $grants[] = $form;
                if ($form['grant_type'] === 'authorization_code') {
                    return [
                        'access_token' => 'first-test-token',
                        'expires_in' => 8 * 86400,
                        'refresh_token' => 'synthetic-refresh',
                        'refresh_token_expires_in' => 60 * 86400,
                    ];
                }
                return [
                    'access_token' => 'renewed-test-token',
                    'expires_in' => 30 * 86400,
                    'scope' => 'w_organization_social,r_organization_social',
                ];
            },
            static function () use (&$now): int {
                return $now;
            },
        );
        $oauth->exchangeCode('synthetic-code');
        $now += 86400;
        self::assertTrue($oauth->status()['expiring']);
        self::assertCount(1, $grants);
        self::assertSame('renewed-test-token', $oauth->accessToken());
        self::assertSame('refresh_token', $grants[1]['grant_type']);
        self::assertSame('synthetic-refresh', $grants[1]['refresh_token']);
        self::assertTrue($oauth->status()['refresh_available']);
        self::assertFalse($oauth->status()['expiring']);
    }

    public function testMissingScopeRejectsGrantWithoutPersistingSecrets(): void
    {
        // A profile-only grant cannot be used as the organization's publisher.
        // Uma autorização apenas de perfil não pode ser usada para publicar pela organização.
        $oauth = new LinkedInOAuth($this->database(), $this->env(), static fn (): array => [
            'access_token' => 'unusable-profile-token',
            'expires_in' => 86400,
            'scope' => 'w_member_social',
        ]);
        try {
            $oauth->exchangeCode('synthetic-code');
            self::fail('Expected a grant without organization scopes to be rejected.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('organization scopes', $e->getMessage());
            self::assertStringNotContainsString('unusable-profile-token', $e->getMessage());
        }
        self::assertSame('not_connected', $oauth->status()['status']);
    }

    public function testRefreshFailureCannotLeakProviderPayloadAndNeverReturnsExpiredToken(): void
    {
        $now = self::NOW;
        $calls = 0;
        $oauth = new LinkedInOAuth(
            $this->database(),
            $this->env(),
            static function (string $url, array $form) use (&$calls): array {
                ++$calls;
                if ($form['grant_type'] === 'refresh_token') {
                    throw new RuntimeException('mock response contains sensitive data');
                }
                return ['access_token' => 'available-until-expiry', 'expires_in' => 8 * 86400, 'refresh_token' => 'mock-refresh-token'];
            },
            static function () use (&$now): int {
                return $now;
            },
        );
        $oauth->exchangeCode('synthetic-code');
        $now += 2 * 86400;
        self::assertSame('available-until-expiry', $oauth->accessToken());
        self::assertTrue($oauth->status()['expiring']);
        $now += 6 * 86400;
        self::assertNull($oauth->accessToken());
        self::assertSame(3, $calls);
    }
}
