<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Social;

use Closure;
use Throwable;

/**
 * One provider's denial or outage must leave the other provider and the public article alone.
 * Uma recusa ou indisponibilidade de uma rede não interfere na outra nem no artigo público.
 */
final class SocialPublisher
{
    public function __construct(private readonly SocialPublication $publication)
    {
    }

    public function run(string $origin, array $env, LinkedInOAuth $oauth, Closure $http): void
    {
        $channels = $this->publication->channels();
        foreach (array_keys(SocialPublication::NETWORKS) as $network) {
            $destination = SocialEnvironment::destination($env, $network);
            $channel = $channels[$network] ?? [];
            if ($network === 'linkedin' && !SocialEnvironment::linkedinEnabled($env)) {
                $this->publication->recordConnection($network, 'pending_approval');
                $this->publication->holdForApproval();
                continue;
            }
            if ($destination === null || ($channel['destination_id'] ?? null) !== $destination) {
                $this->publication->recordConnection($network, 'destination_not_verified');
                continue;
            }
            try {
                $token = $network === 'linkedin' ? $oauth->accessToken() : ($env['FB_PAGE_ACCESS_TOKEN'] ?? null);
                $version = $env[$network === 'linkedin' ? 'LI_API_VERSION' : 'FB_API_VERSION'] ?? '';
                $versionPattern = $network === 'linkedin' ? '/\A[0-9]{6}\z/' : '/\Av[0-9]+\.[0-9]+\z/';
                if (!is_string($token) || !preg_match('/\A[!-~]+\z/', $token) || !preg_match($versionPattern, $version)) {
                    $this->publication->recordConnection($network, 'not_configured');
                    continue;
                }
                $publisher = $network === 'linkedin'
                    ? new LinkedInPublisher($destination, $version, $token, $http)
                    : new FacebookPublisher($destination, $version, $token, $http);
                // Verify a Page's identity in read-only mode. A user token must never reach a feed POST.
                // Verifica a identidade da Página em leitura. Um token pessoal nunca chega ao POST do feed.
                if ($publisher instanceof FacebookPublisher && $this->publication->connectionCheckDue($network)) {
                    $probe = $publisher->verifyDestination();
                    $this->publication->recordConnection($network, $probe['ok'] ? 'connected' : 'page_token_not_verified',
                        $probe['ok'] ? self::facebookExpiry($env,$version,$token,$http) : null);
                    if (!$probe['ok']) continue;
                }
                if (empty($channel['enabled'])) continue;
                foreach ($this->publication->pending($network) as $article) {
                    $article['url'] = ArticleLinks::url($origin, $article);
                    if (!$this->publication->claim($article['page_id'], $network, $destination)) continue;
                    try {
                        $result = $publisher->publish($article);
                    } catch (Throwable) {
                        $result = ['ok'=>false,'remote_id'=>null,'url'=>null,'error'=>'delivery_uncertain','retryable'=>false,'uncertain'=>true];
                    }
                    $this->publication->finish($article['page_id'], $network, $result);
                    // A locally unexpired OAuth token can still be revoked or lack the right role.
                    // Um token OAuth ainda no prazo pode ter sido revogado ou não ter o papel necessário.
                    if ($network === 'linkedin' && in_array($result['error'], ['http_401','http_403'], true)) {
                        $this->publication->recordConnection($network,'authorization_rejected');
                        break;
                    }
                    if ($network === 'linkedin' && $result['ok']) {
                        $this->publication->recordConnection($network,'connected');
                    }
                    if ($network === 'facebook' && !$result['ok']) {
                        $this->publication->recordConnection($network, 'check_page_connection');
                    }
                }
            } catch (Throwable) {
                // Never include a provider payload, URL query, or secret in the log or panel.
                // Nunca inclui resposta do provedor, parâmetros de URL ou segredo no log ou painel.
                $this->publication->recordConnection($network, 'connection_error');
            }
        }
    }

    private static function facebookExpiry(array $env, string $version, string $token, Closure $http): ?int
    {
        // Optional introspection uses the app credential only at Meta and stores only the expiry.
        // A inspeção opcional usa a credencial do aplicativo somente na Meta e guarda apenas o vencimento.
        $id = $env['FB_APP_ID'] ?? '';
        $secret = $env['FB_APP_SECRET'] ?? '';
        if (!preg_match('/\A[0-9]+\z/', $id) || !preg_match('/\A[A-Za-z0-9]+\z/',$secret)) return null;
        try {
            $probe = $http('GET', 'https://graph.facebook.com/'.$version.'/debug_token?'.http_build_query(['input_token'=>$token]),
                ['Authorization: Bearer '.$id.'|'.$secret],null);
            if (($probe['status'] ?? null) !== 200) return null;
            $data = json_decode($probe['body'] ?? '',true)['data'] ?? [];
            $expires = $data['expires_at'] ?? 0;
            return ($data['is_valid'] ?? false) === true && is_int($expires) && $expires > 0 ? $expires : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
