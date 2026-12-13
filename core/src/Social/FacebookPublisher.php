<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Social;

use Closure;
use Throwable;

final class FacebookPublisher implements NetworkPublisher
{
    /**
     * @param Closure(string, string, array, ?string): array $http
     */
    public function __construct(
        private readonly string $id,
        private readonly string $version,
        private readonly string $token,
        private readonly Closure $http,
    ) {
    }

    private function endpoint(): ?string
    {
        return NetworkPublishResult::validCredentials($this->id, $this->token)
            && preg_match('/\Av[0-9]+\.[0-9]+\z/', $this->version) === 1
            ? 'https://graph.facebook.com/'.$this->version : null;
    }

    /**
     * Verify the token resolves to the configured Page, never to a member or a different destination.
     * Verifica se o token aponta para a Página configurada, nunca para um perfil ou outro destino.
     *
     * @return array{ok: bool, error: ?string, retryable: bool}
     */
    public function verifyDestination(): array
    {
        $endpoint = $this->endpoint();
        if ($endpoint === null) {
            return ['ok' => false, 'error' => 'configuration_invalid', 'retryable' => false];
        }

        // Use the exact same bearer token for identity and delivery. GET changes nothing remotely.
        // Usa exatamente o mesmo token para a verificação e para o envio. GET não altera nada remotamente.
        try {
            $response = ($this->http)('GET', $endpoint.'/me?fields=id,name', $this->headers(), null);
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'page_verification_unavailable', 'retryable' => true];
        }
        $status = (int) ($response['status'] ?? 0);
        if ($status !== 200) {
            return [
                'ok' => false,
                'error' => $status >= 400 && $status <= 599 ? 'page_verification_http_'.$status : 'page_verification_unavailable',
                'retryable' => $status === 0 || $status === 408 || $status === 429 || ($status >= 500 && $status <= 599),
            ];
        }
        $body = json_decode((string) ($response['body'] ?? ''), true);
        $verified = is_array($body) && is_string($body['id'] ?? null) && $body['id'] === $this->id;
        return ['ok' => $verified, 'error' => $verified ? null : 'page_token_destination_mismatch', 'retryable' => false];
    }

    private function headers(): array
    {
        return ['Authorization: Bearer '.$this->token];
    }

    public function publish(array $article): array
    {
        $url = NetworkPublishResult::articleUrl($article);
        $title = NetworkPublishResult::title($article);
        $endpoint = $this->endpoint();
        if ($url === null || $title === '' || $endpoint === null) {
            return NetworkPublishResult::failure($endpoint === null ? 'configuration_invalid' : 'article_invalid');
        }

        $identity = $this->verifyDestination();
        if (!$identity['ok']) {
            return NetworkPublishResult::failure($identity['error'], retryable: $identity['retryable']);
        }

        $body = http_build_query([
            'message' => trim($title."\n\n".NetworkPublishResult::summary($article)),
            'link' => $url,
        ], '', '&', PHP_QUERY_RFC3986);
        try {
            $response = ($this->http)(
                'POST',
                $endpoint.'/'.$this->id.'/feed',
                [...$this->headers(), 'Content-Type: application/x-www-form-urlencoded'],
                $body,
            );
        } catch (Throwable) {
            return NetworkPublishResult::failure('post_unconfirmed', uncertain: true);
        }

        $status = (int) ($response['status'] ?? 0);
        if ($status !== 200 && $status !== 201) {
            return NetworkPublishResult::postFailure($status);
        }

        // A success without a correctly scoped remote ID is ambiguous, never a reason to retry.
        // Um sucesso sem ID remoto no escopo correto é incerto, nunca um motivo para reenviar.
        $data = json_decode((string) ($response['body'] ?? ''), true);
        $id = is_array($data) && is_string($data['id'] ?? null) ? $data['id'] : '';
        $postId = preg_match('/\A(?:'.preg_quote($this->id, '/').'_)?([0-9]+)\z/', $id, $parts) === 1 ? $parts[1] : '';
        if ($postId === '') {
            return NetworkPublishResult::failure('remote_id_missing_or_invalid', uncertain: true);
        }

        return NetworkPublishResult::success(
            $id,
            'https://www.facebook.com/permalink.php?story_fbid='.$postId.'&id='.$this->id,
        );
    }
}
