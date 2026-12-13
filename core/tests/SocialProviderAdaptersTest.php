<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use UsinaDocs\Core\Social\FacebookPublisher;
use UsinaDocs\Core\Social\LinkedInPublisher;

final class SocialProviderAdaptersTest extends TestCase
{
    private const ARTICLE = ['title' => 'Resumo #Financeiro', 'summary' => 'Conciliação e fechamento.', 'url' => 'https://news.usinabr.com.br/pt/p/financeiro'];

    public function testFacebookPostsOnlyAfterResolvingExactlyTheConfiguredPage(): void
    {
        // The mock records the calls so there is evidence of the read-before-write boundary.
        // O mock registra as chamadas para comprovar a verificação antes do envio.
        $calls = [];
        $publisher = new FacebookPublisher('777', 'v27.0', 'synthetic-fb-token', static function (...$call) use (&$calls): array {
            $calls[] = $call;
            return count($calls) === 1
                ? ['status' => 200, 'headers' => [], 'body' => '{"id":"777","name":"Fictional Page"}']
                : ['status' => 200, 'headers' => [], 'body' => '{"id":"777_888"}'];
        });

        $result = $publisher->publish(self::ARTICLE);

        self::assertTrue($result['ok']);
        self::assertSame('777_888', $result['remote_id']);
        self::assertSame('https://www.facebook.com/permalink.php?story_fbid=888&id=777', $result['url']);
        self::assertCount(2, $calls);
        self::assertSame(['GET', 'https://graph.facebook.com/v27.0/me?fields=id,name', ['Authorization: Bearer synthetic-fb-token'], null], $calls[0]);
        self::assertSame('POST', $calls[1][0]);
        self::assertSame('https://graph.facebook.com/v27.0/777/feed', $calls[1][1]);
        self::assertContains('Authorization: Bearer synthetic-fb-token', $calls[1][2]);
        parse_str($calls[1][3], $body);
        self::assertSame(self::ARTICLE['url'], $body['link']);
        self::assertSame(self::ARTICLE['title']."\n\n".self::ARTICLE['summary'], $body['message']);
    }

    public function testFacebookRejectsAPersonalOrWrongPageTokenWithoutPosting(): void
    {
        // A token accepted by Graph is insufficient when its identity does not match the destination.
        // Um token aceito pela Graph é insuficiente quando sua identidade não corresponde ao destino.
        $methods = [];
        $publisher = new FacebookPublisher('777', 'v27.0', 'synthetic-fb-token', static function (string $method) use (&$methods): array {
            $methods[] = $method;
            return ['status' => 200, 'headers' => [], 'body' => '{"id":"999","name":"Fictional Person"}'];
        });
        $result = $publisher->publish(self::ARTICLE);
        self::assertSame(['GET'], $methods);
        self::assertFalse($result['ok']);
        self::assertSame('page_token_destination_mismatch', $result['error']);
        self::assertFalse($result['retryable']);
        self::assertFalse($result['uncertain']);
    }

    public function testLinkedInPublishesAnArticleAsAnOrganizationAndReadsItsResponseHeader(): void
    {
        // Capture the payload and verify that no member URN or generic link post can be emitted.
        // Captura o payload e verifica que não sai URN de perfil nem post de link genérico.
        $calls = [];
        $publisher = new LinkedInPublisher('2352606', '202609', 'synthetic-li-token', static function (...$call) use (&$calls): array {
            $calls[] = $call;
            return ['status' => 201, 'headers' => ['X-RestLi-ID' => ['urn:li:share:77']], 'body' => ''];
        });
        $result = $publisher->publish(self::ARTICLE);
        self::assertTrue($result['ok']);
        self::assertSame('urn:li:share:77', $result['remote_id']);
        self::assertSame('https://www.linkedin.com/feed/update/urn:li:share:77/', $result['url']);
        self::assertCount(1, $calls);
        self::assertSame('POST', $calls[0][0]);
        self::assertSame('https://api.linkedin.com/rest/posts', $calls[0][1]);
        self::assertContains('LinkedIn-Version: 202609', $calls[0][2]);
        self::assertContains('X-Restli-Protocol-Version: 2.0.0', $calls[0][2]);
        $body = json_decode($calls[0][3], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('urn:li:organization:2352606', $body['author']);
        self::assertSame('PUBLIC', $body['visibility']);
        self::assertSame('PUBLISHED', $body['lifecycleState']);
        self::assertSame("Resumo \\#Financeiro\n\nConciliação e fechamento.", $body['commentary']);
        self::assertSame(
            ['source' => self::ARTICLE['url'], 'title' => self::ARTICLE['title'], 'description' => self::ARTICLE['summary']],
            $body['content']['article'],
        );
    }

    public function testProviderRateLimitIsTheOnlyAutomaticallyRetryablePostError(): void
    {
        // An explicit rate limit rejects a request, while timeout/server failure could conceal a delivery.
        // Um limite explícito rejeita a requisição, enquanto timeout/falha do servidor pode ocultar um envio.
        foreach ([429, 401, 403, 408, 502, 200, 201] as $status) {
            $publisher = new LinkedInPublisher('2352606', '202609', 'synthetic-li-token', static fn (): array =>
                ['status' => $status, 'headers' => [], 'body' => 'sensitive provider response']);
            $result = $publisher->publish(self::ARTICLE);
            self::assertFalse($result['ok']);
            self::assertSame($status === 429, $result['retryable']);
            self::assertSame(in_array($status, [408, 502, 200, 201], true), $result['uncertain']);
            self::assertStringNotContainsString('sensitive', $result['error']);
        }
    }

    public function testTransportExceptionIsUncertainAndItsMessageIsNotReturned(): void
    {
        // The exception may contain the authorization header; it must never reach logs or history.
        // A exceção pode conter o cabeçalho de autorização; não deve chegar a logs nem ao histórico.
        $publisher = new LinkedInPublisher('2352606', '202609', 'synthetic-li-token', static fn (): never =>
            throw new RuntimeException('sensitive synthetic-li-token'));
        $result = $publisher->publish(self::ARTICLE);
        self::assertSame('post_unconfirmed', $result['error']);
        self::assertTrue($result['uncertain']);
        self::assertFalse($result['retryable']);
    }

    public function testSuccessWithoutAMatchingFacebookPostIdIsNotRepeated(): void
    {
        // A missing or inconsistent remote ID is not evidence that Facebook did not publish.
        // Um ID remoto ausente ou inconsistente não comprova que o Facebook deixou de publicar.
        $publisher = new FacebookPublisher('777', 'v27.0', 'synthetic-fb-token', static fn (string $method): array =>
            ['status' => 200, 'headers' => [], 'body' => $method === 'GET' ? '{"id":"777"}' : '{"id":"999_111"}']);
        $result = $publisher->publish(self::ARTICLE);
        self::assertSame('remote_id_missing_or_invalid', $result['error']);
        self::assertTrue($result['uncertain']);
        self::assertFalse($result['retryable']);
    }

    public function testInvalidIdsCannotChangeTheTransportTarget(): void
    {
        // Neither adapter can be induced to use an arbitrary authority or a member URN.
        // Nenhum adaptador pode ser induzido a acessar outro host ou a usar um URN de perfil.
        foreach ([
            new FacebookPublisher('777/feed', 'v27.0', 'synthetic-fb-token', static fn (): never => self::fail('Unexpected HTTP')),
            new LinkedInPublisher('urn:li:person:abc', '202609', 'synthetic-li-token', static fn (): never => self::fail('Unexpected HTTP')),
        ] as $publisher) {
            self::assertSame('configuration_invalid', $publisher->publish(self::ARTICLE)['error']);
        }
    }
}
