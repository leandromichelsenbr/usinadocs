<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Presentation;

use Slim\App;
use Slim\Views\Twig;
use UsinaDocs\Core\Authentication\Roles;
use UsinaDocs\Core\Content\PublicationBatch;
use UsinaDocs\Core\Social\SocialPublication;
use UsinaDocs\Core\Social\LinkedInOAuth;

final class SocialRoutes
{
    public static function register(App $app, Twig $twig, SocialPublication $social, LinkedInOAuth $oauth, array $env): void
    {
        // Only administrators manage the organization's external channels. Shared middleware checks CSRF on POST.
        // Somente administradores gerenciam os canais externos da organização. O middleware comum verifica CSRF no POST.
        $app->get('/admin/social', static function ($request, $response) use ($twig, $social, $oauth, $env) {
            if (!Roles::canManageUsers($_SESSION['user'] ?? null)) {
                return $response->withStatus(403);
            }

            return $twig->render($response, 'social-admin.twig', [
                'networks' => SocialPublication::NETWORKS,
                'languages' => PublicationBatch::LANGUAGES,
                'channels' => $social->channels(),
                'deliveries' => $social->recent(),
                'connection_states' => $social->connectionStates(),
                'linkedin_oauth' => $oauth->status(),
                'linkedin_reply' => $request->getQueryParams()['oauth'] ?? null,
                'facebook_configured' => !empty($env['FB_PAGE_ACCESS_TOKEN']),
                'saved' => ($request->getQueryParams()['saved'] ?? null) === '1',
                'invalid_destination' => ($request->getQueryParams()['error'] ?? null) === 'destination',
            ])->withHeader('Cache-Control', 'no-store');
        });

        // One-use state binds authorization to the administrator's current session. Never echo provider errors.
        // O estado de uso único vincula a autorização à sessão atual do administrador. Nunca ecoa erros do provedor.
        $app->post('/admin/social/linkedin/connect', static function ($request, $response) use ($oauth) {
            if (!Roles::canManageUsers($_SESSION['user'] ?? null)) return $response->withStatus(403);
            if (!$oauth->enabled()) return $response->withStatus(303)->withHeader('Location','/admin/social?oauth=disabled');
            try {
                $state = bin2hex(random_bytes(32));
                $location = $oauth->authorizationUrl($state);
                $_SESSION['linkedin_social_state'] = [
                    'value'=>$state,'until'=>time()+600,'user'=>$_SESSION['user'],
                ];
                return $response->withStatus(303)->withHeader('Location',$location)->withHeader('Cache-Control','no-store');
            } catch (\Throwable) {
                return $response->withStatus(303)->withHeader('Location','/admin/social?oauth=error');
            }
        });
        $app->get('/linkedin/callback', static function ($request, $response) use ($oauth, $social) {
            $state = $_SESSION['linkedin_social_state'] ?? null;
            unset($_SESSION['linkedin_social_state']);
            if (!Roles::canManageUsers($_SESSION['user'] ?? null)) return $response->withStatus(403);
            $query=$request->getQueryParams();
            $verified = $oauth->enabled() && is_array($state) && $state['until'] >= time()
                && $state['user'] === $_SESSION['user'] && is_string($query['state'] ?? null)
                && hash_equals($state['value'],$query['state']) && is_string($query['code'] ?? null)
                && !isset($query['error']);
            $outcome='error';
            if ($verified) {
                try { $oauth->exchangeCode($query['code']); $social->recordConnection('linkedin','oauth_saved'); $outcome='connected'; } catch (\Throwable) {}
            }
            return $response->withStatus(303)->withHeader('Location','/admin/social?oauth='.$outcome)
                ->withHeader('Cache-Control','no-store')->withHeader('Referrer-Policy','no-referrer');
        });

        $app->post('/admin/social/{network}', static function ($request, $response, array $args) use ($social) {
            if (!Roles::canManageUsers($_SESSION['user'] ?? null)) {
                return $response->withStatus(403);
            }

            $input = (array) $request->getParsedBody();
            $network = $args['network'];
            $language = $input['language'] ?? null;
            if (!isset(SocialPublication::NETWORKS[$network]) || !is_string($language) || !isset(PublicationBatch::LANGUAGES[$language])) {
                return $response->withStatus(400);
            }

            // Provider endpoints accept numeric organization or Page IDs. Never accept an arbitrary destination URL.
            // As APIs recebem IDs numéricos de organizações ou Páginas. Não aceita uma URL de destino arbitrária.
            $enabled = ($input['enabled'] ?? null) === '1';
            $destination = $input['destination'] ?? '';
            if (!is_string($destination) || ($destination === '' ? $enabled : !preg_match('/\A[1-9][0-9]{0,24}\z/', $destination))) {
                return $response->withStatus(303)->withHeader('Location', '/admin/social?error=destination');
            }

            $social->saveChannel($network, $language, $enabled, $destination);
            return $response->withStatus(303)->withHeader('Location', '/admin/social?saved=1');
        });

        $app->post('/admin/social/{network}/retry/{page}', static function ($request, $response, array $args) use ($social) {
            if (!Roles::canManageUsers($_SESSION['user'] ?? null)) {
                return $response->withStatus(403);
            }

            $social->retryRejected($args['page'], $args['network']);
            return $response->withStatus(303)->withHeader('Location', '/admin/social');
        });
    }
}
