<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Social;

final class NetworkPublishResult
{
    public static function success(string $id, string $url): array
    {
        return ['ok' => true, 'remote_id' => $id, 'url' => $url, 'error' => null, 'retryable' => false, 'uncertain' => false];
    }

    public static function failure(string $error, bool $retryable = false, bool $uncertain = false): array
    {
        return ['ok' => false, 'remote_id' => null, 'url' => null, 'error' => $error, 'retryable' => $retryable && !$uncertain, 'uncertain' => $uncertain];
    }

    public static function postFailure(int $status): array
    {
        // Persist only a bounded error label; a provider body or exception can contain credentials.
        // Persiste apenas um rótulo de erro controlado; uma resposta ou exceção do provedor pode conter credenciais.
        if ($status >= 400 && $status < 500 && $status !== 408) {
            return self::failure('http_'.$status, retryable: $status === 429);
        }
        return self::failure('post_unconfirmed', uncertain: true);
    }

    public static function validCredentials(string $id, string $token): bool
    {
        // Numeric IDs and header-safe tokens prevent a credential from changing the fixed endpoint or headers.
        // IDs numéricos e tokens seguros para cabeçalhos impedem que a credencial altere o endpoint fixo ou os cabeçalhos.
        return preg_match('/\A[0-9]{1,32}\z/', $id) === 1
            && preg_match('/\A[A-Za-z0-9._~+\/=-]+\z/', $token) === 1;
    }

    public static function articleUrl(array $article): ?string
    {
        // Publish the canonical HTTPS article URL, not a private URL containing embedded credentials.
        // Publica a URL canônica HTTPS do artigo, não uma URL privada com credenciais embutidas.
        $url = $article['url'] ?? null;
        if (!is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || !isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return null;
        }
        return $url;
    }

    public static function title(array $article): string
    {
        return self::excerpt($article['title'] ?? '', 200);
    }

    public static function summary(array $article): string
    {
        return self::excerpt($article['summary'] ?? '', 320);
    }

    private static function excerpt(mixed $text, int $max): string
    {
        // Match Unicode characters, not bytes, so truncation cannot split an accented letter.
        // Limita por caracteres Unicode, não bytes, para não cortar uma letra acentuada no meio.
        if (!is_string($text)) {
            return '';
        }
        $plain = trim($text);
        return preg_match('/\A.{0,'.$max.'}/us', $plain, $match) === 1 ? rtrim($match[0]) : '';
    }
}
