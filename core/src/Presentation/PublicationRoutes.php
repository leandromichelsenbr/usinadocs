<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Presentation;

use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Slim\App;
use Slim\Views\Twig;
use UsinaDocs\Core\Authentication\Roles;
use UsinaDocs\Core\Content\PageCovers;
use UsinaDocs\Core\Content\PageAlerts;
use UsinaDocs\Core\Content\NewsFeaturedArticle;
use UsinaDocs\Core\Content\PageEditorialReview;
use UsinaDocs\Core\Content\PageEvidence;
use UsinaDocs\Core\Content\PagePublicStatus;
use UsinaDocs\Core\Content\PublicationBatch;
use UsinaDocs\Core\Content\PublishedPageRepository;
use UsinaDocs\Core\Media\MediaLibrary;
use UsinaDocs\Core\Security\CsrfToken;

final class PublicationRoutes
{
    public static function register(
        App $app,
        Twig $twig,
        PublicationBatch $batch,
        PublishedPageRepository $pages,
        PageCovers $covers,
        MediaLibrary $media,
        PageAlerts $alerts,
        PagePublicStatus $status,
        PageEditorialReview $reviews,
        PageEvidence $evidence,
        NewsFeaturedArticle $featured,
    ): void {
        $display = static function (ResponseInterface $response, string $pageId, ?string $error = null, ?array $evidenceForm = null) use ($twig, $batch, $media, $alerts, $status, $reviews, $evidence, $featured): ResponseInterface {
            $release = $batch->preview($pageId);
            if ($release === null) {
                return $response->withStatus(404);
            }

            return $twig->render($response, 'publication-release.twig', [
                'page_id' => $pageId,
                'release' => $release,
                'images' => $media->all(),
                'critical' => $alerts->isCritical($pageId),
                'featured' => $featured->current() === $pageId,
                'public_status' => $status->of($pageId),
                'effective_status' => $evidence->effectiveStatus($pageId, $status->of($pageId)),
                'editorial_reviewed_at' => $reviews->of($pageId),
                // After a validation error, show what the editor typed instead of discarding it.
                // Depois de um erro de validação, mostra o que o editor digitou em vez de descartá-lo.
                'evidence_form' => $evidenceForm ?? PageEvidence::toForm($evidence->of($pageId)),
                'evidence_required' => $evidence->requiresFor($pageId),
                'error' => $error,
            ])->withHeader('Cache-Control', 'no-store');
        };

        // Draft markup is never served through a public article URL or cached for another reader.
        // O HTML de rascunho nunca é servido pelo endereço público da matéria nem guardado para outro leitor.
        $app->get('/admin/pages/{id}/preview/{language:pt|en|es}', static function ($request, $response, array $args) use ($pages, $twig) {
            if (!Roles::canEdit($_SESSION['user'] ?? null)) return $response->withStatus(403);
            $page = $pages->findForPreview($args['id'], $args['language']);
            if ($page === null) return $response->withStatus(404);

            return $twig->render($response, 'page.twig', [
                'page' => $page, 'can_edit' => false, 'editorial_preview' => true,
            ])->withHeader('Cache-Control', 'no-store')->withHeader('X-Robots-Tag', 'noindex')
                ->withHeader('X-Frame-Options', 'SAMEORIGIN');
        });

        $app->get('/admin/pages/{id}/release', static function ($request, $response, array $args) use ($display) {
            if (!Roles::canEdit($_SESSION['user'] ?? null)) return $response->withStatus(403);
            return $display($response, $args['id']);
        });

        $app->post('/admin/pages/{id}/release', static function ($request, $response, array $args) use ($batch, $display) {
            if (!self::authorizedPost($request)) return $response->withStatus(403);
            $snapshot = ((array) $request->getParsedBody())['snapshot'] ?? '';
            try {
                $batch->publish($args['id'], is_string($snapshot) ? $snapshot : '');
            } catch (RuntimeException $error) {
                if ($error instanceof \PDOException) throw $error;
                return $display($response->withStatus(409), $args['id'], $error->getMessage());
            }

            return $response->withHeader('Location', '/admin/pages/'.$args['id'].'/release')->withStatus(303);
        });

        // EN: The release screen changes a single shared selection, guarded by the same role and CSRF checks as publication.
        // PT: A tela de publicação altera uma escolha compartilhada, protegida pelo mesmo papel e token CSRF da publicação.
        $app->post('/admin/pages/{id}/featured', static function ($request, $response, array $args) use ($featured, $batch, $display) {
            if (!self::authorizedPost($request)) return $response->withStatus(403);
            if ($batch->preview($args['id']) === null) return $response->withStatus(404);
            $action = ((array) $request->getParsedBody())['featured'] ?? null;
            if (!in_array($action, ['0', '1'], true)) return $response->withStatus(422);
            try {
                if ($action === '1') $featured->select($args['id']);
                else $featured->clear($args['id']);
            } catch (InvalidArgumentException) {
                return $display($response->withStatus(422), $args['id'], 'Somente notícias publicadas e visíveis podem ser escolhidas como destaque.');
            }
            return $response->withHeader('Location', '/admin/pages/'.$args['id'].'/release#destaque')->withStatus(303);
        });

        // Treat the shared alert as an editorial setting, with the same role and token protection as the cover.
        // Trata o alerta compartilhado como opção editorial, com a mesma proteção de papel e token da capa.
        $app->post('/admin/pages/{id}/critical-alert', static function ($request, $response, array $args) use ($alerts, $batch, $display) {
            if (!self::authorizedPost($request)) return $response->withStatus(403);
            if ($batch->preview($args['id']) === null) return $response->withStatus(404);
            $critical = ((array) $request->getParsedBody())['critical'] ?? null;
            if (!in_array($critical, ['0', '1'], true)) return $response->withStatus(422);
            try {
                $alerts->setCritical($args['id'], $critical === '1');
            } catch (InvalidArgumentException $error) {
                return $display($response->withStatus(422), $args['id'], $error->getMessage());
            }

            return $response->withHeader('Location', '/admin/pages/'.$args['id'].'/release#alerta')->withStatus(303);
        });

        // The public status is an editorial setting shared by all editions. It does not publish or unpublish revisions.
        // A situação pública é uma opção editorial compartilhada pelas edições. Ela não publica nem retira revisões.
        $app->post('/admin/pages/{id}/public-status', static function ($request, $response, array $args) use ($status, $batch, $evidence, $display) {
            if (!self::authorizedPost($request)) return $response->withStatus(403);
            if ($batch->preview($args['id']) === null) return $response->withStatus(404);
            $value = ((array) $request->getParsedBody())['public_status'] ?? null;
            if (!PagePublicStatus::isValid($value)) return $response->withStatus(422);
            // When the content type requires evidence, "published" is refused until the record is complete.
            // Quando o tipo de conteúdo exige evidência, "published" é recusado até o registro estar completo.
            if ($value === PagePublicStatus::PUBLISHED && !$evidence->allowsPublished($args['id'])) {
                return $display($response->withStatus(422), $args['id'], 'Esta página exige um registro de evidência com ao menos uma fonte e uma verificação antes da situação “Publicada”.');
            }
            $status->set($args['id'], $value);

            return $response->withHeader('Location', '/admin/pages/'.$args['id'].'/release#situacao')->withStatus(303);
        });

        // Recording a review is a deliberate editorial claim. The server sets the time, so a form cannot backdate it.
        // Registrar uma revisão é uma afirmação editorial deliberada. O servidor define o horário, então um formulário não pode retroagi-lo.
        $app->post('/admin/pages/{id}/editorial-review', static function ($request, $response, array $args) use ($reviews, $batch, $display) {
            if (!self::authorizedPost($request)) return $response->withStatus(403);
            if ($batch->preview($args['id']) === null) return $response->withStatus(404);
            try {
                $reviews->record($args['id']);
            } catch (InvalidArgumentException $error) {
                return $display($response->withStatus(422), $args['id'], $error->getMessage());
            }

            return $response->withHeader('Location', '/admin/pages/'.$args['id'].'/release#revisao')->withStatus(303);
        });

        // Evidence is editorial data about the page, not a revision: saving it never publishes or changes content.
        // A evidência é um dado editorial sobre a página, não uma revisão: salvá-la nunca publica nem altera o conteúdo.
        $app->post('/admin/pages/{id}/evidence', static function ($request, $response, array $args) use ($evidence, $batch, $display) {
            if (!self::authorizedPost($request)) return $response->withStatus(403);
            if ($batch->preview($args['id']) === null) return $response->withStatus(404);
            $form = (array) $request->getParsedBody();
            try {
                $evidence->save($args['id'], PageEvidence::fromForm($form));
            } catch (InvalidArgumentException $error) {
                $typed = ['sources' => (string) ($form['sources'] ?? ''), 'checks' => (string) ($form['checks'] ?? ''), 'pending' => (string) ($form['pending'] ?? ''), 'public' => ($form['public'] ?? '') === '1'];
                return $display($response->withStatus(422), $args['id'], $error->getMessage(), $typed);
            }

            return $response->withHeader('Location', '/admin/pages/'.$args['id'].'/release#evidencia')->withStatus(303);
        });

        $app->post('/admin/pages/{id}/cover', static function ($request, $response, array $args) use ($batch, $covers, $display) {
            if (!self::authorizedPost($request)) return $response->withStatus(403);
            if ($batch->preview($args['id']) === null) return $response->withStatus(404);
            $mediaId = ((array) $request->getParsedBody())['cover'] ?? null;
            if (!is_string($mediaId)) return $response->withStatus(422);
            try {
                $covers->set($args['id'], $mediaId === '' ? null : $mediaId);
            } catch (InvalidArgumentException $error) {
                return $display($response->withStatus(422), $args['id'], $error->getMessage());
            }

            return $response->withHeader('Location', '/admin/pages/'.$args['id'].'/release#capa')->withStatus(303);
        });
    }

    private static function authorizedPost(ServerRequestInterface $request): bool
    {
        // EN: The CsrfToken middleware already rejected forged requests; checking again here keeps
        // this route safe even if it is ever registered on an application without that middleware.
        // PT: O middleware CsrfToken já recusou requisições forjadas; conferir de novo aqui mantém
        // a rota segura mesmo se um dia ela for registrada numa aplicação sem esse middleware.
        $token = ((array) $request->getParsedBody())[CsrfToken::FIELD] ?? null;
        return Roles::canEdit($_SESSION['user'] ?? null) && CsrfToken::isValid($token);
    }
}
