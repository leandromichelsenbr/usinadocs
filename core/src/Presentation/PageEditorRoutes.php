<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Presentation;

use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Views\Twig;
use UsinaDocs\Core\Authentication\Roles;
use UsinaDocs\Core\Content\ArticleSections;
use UsinaDocs\Core\Content\ArticleEditorial;
use UsinaDocs\Core\Content\ArticleTags;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Content\ReusableArtifactService;
use UsinaDocs\Core\Media\MediaLibrary;
use UsinaDocs\Core\Social\SocialPublication;

final class PageEditorRoutes
{
    public static function register(
        App $app, Twig $twig, EditorialService $editorial, ReusableArtifactService $artifacts,
        MediaLibrary $media, ArticleSections $sections, ArticleEditorial $articleEditorial, SocialPublication $social,
    ): void {
        // The same form serves new pages and each draft edition, while interface language is a separate preference.
        // O mesmo formulário atende páginas novas e cada edição em rascunho. O idioma da interface é uma preferência separada.
        $form = static function (ServerRequestInterface $request, ResponseInterface $response, array $args, array $submitted = []) use ($twig, $editorial, $artifacts, $media, $sections, $articleEditorial, $social): ResponseInterface {
            if (!Roles::canEdit($_SESSION['user'] ?? null)) return $response->withHeader('Location', '/login')->withStatus(302);

            $id = $args['id'] ?? null;
            $language = $args['language'] ?? 'pt';
            $page = $id === null ? null : (isset($args['language'])
                ? $editorial->localizedDraft($id, $language)
                : $editorial->draft($id));
            if ($id !== null && $page === null) return $response->withStatus(404);
            $query = $request->getQueryParams();
            $missing = is_string($query['missing'] ?? null) ? $query['missing'] : '';
            $failed = ($submitted !== [] && !isset($submitted['tags_error'])) || ($query['section_error'] ?? null) === '1';
            $blocks = $submitted['blocks'] ?? ($id === null ? [] : $editorial->blocksForDraft($id, $language));
            // Tags have their own field and are shared by the three published editions.
            // As hashtags têm campo próprio e são compartilhadas pelas três edições publicadas.
            $tags = array_column(ArticleTags::fromBlocks($blocks), 'label');

            return $twig->render($response, 'page-form.twig', [
                'page' => $page, 'media' => $media->all(), 'models' => $editorial->editorialModels(),
                'reusable_artifacts' => $artifacts->publishedCatalog($language),
                'blocks' => array_values(array_filter($blocks, static fn ($block): bool => ($block['type'] ?? null) !== ArticleTags::BLOCK)),
                'tag_input' => $submitted['tag_input'] ?? ($tags === [] ? '' : '#'.implode(' #', $tags)),
                'submitted' => $submitted,
                'missing' => $missing, 'section_error' => $failed,
                'article_editorial' => $id === null ? ['kind' => 'news', 'related_guide_id' => null] : $articleEditorial->get($id),
                'social_opt_out' => $submitted['social_opt_out'] ?? ($id !== null && $social->optedOut($id)),
                'available_guides' => $articleEditorial->publishedGuides($id),
                'sections' => $sections->availableFor($id), 'selected_section' => $id === null ? null : $sections->sectionFor($id),
            ])->withHeader('Cache-Control', 'no-store');
        };

        $save = static function (ServerRequestInterface $request, ResponseInterface $response, array $args) use ($editorial, $sections, $form, $articleEditorial, $social): ResponseInterface {
            if (!Roles::canEdit($_SESSION['user'] ?? null)) return $response->withHeader('Location', '/login')->withStatus(302);

            $id = $args['id'] ?? null;
            $language = $args['language'] ?? 'pt';
            if ($id !== null && $editorial->localizedDraft($id, $language) === null) return $response->withStatus(404);

            $input = (array) $request->getParsedBody();
            $title = trim((string) ($input['title'] ?? ''));
            $summary = trim((string) ($input['summary'] ?? ''));
            $contentType = (string) ($input['content_type'] ?? 'reference');
            $section = $input['article_section'] ?? $input['news_section'] ?? null;
            $kind = $input['editorial_kind'] ?? null;
            $guide = $input['related_guide_id'] ?? '';
            $tagInput = $input['article_tags'] ?? null;
            $slug = trim((string) ($input['slug'] ?? ''));
            $blocks = json_decode((string) ($input['blocks_json'] ?? '[]'), true);
            $editPath = static fn (?string $pageId): string => $pageId === null ? '/admin/pages/new'
                : '/admin/pages/'.$pageId.(isset($args['language']) ? '/'.$language : '').'/edit';

            $submitted = [
                'title' => $title, 'summary' => $summary, 'slug' => $slug,
                'content_type' => $contentType, 'blocks' => is_array($blocks) ? $blocks : [],
            ];
            // Older forms omit the marker and leave the saved article preference untouched.
            // Formulários antigos omitem o marcador e preservam a preferência existente.
            if (($input['social_option_present'] ?? null) === '1') {
                $submitted['social_opt_out'] = ($input['social_opt_out'] ?? null) === '1';
            }
            if (is_string($tagInput)) {
                $submitted['tag_input'] = $tagInput;
            }
            $tags = [];
            if ($contentType === 'article' && $language === 'pt') {
                try {
                    if ($tagInput !== null && !is_string($tagInput)) {
                        throw new InvalidArgumentException('Invalid hashtags.');
                    }
                    $tags = $tagInput === null
                        ? ArticleTags::fromBlocks($id === null ? [] : $editorial->blocksForDraft($id, $language))
                        : ArticleTags::parse($tagInput);
                } catch (InvalidArgumentException) {
                    return $form($request, $response->withStatus(422), $args, $submitted + ['tags_error' => true]);
                }
            }

            // An unavailable section must not cause an otherwise normal submission to overwrite the current section.
            // Uma editoria indisponível não deve fazer um envio normal substituir o vínculo atual.
            if ($contentType === 'article' && $section !== null
                && (!is_string($section) || !$sections->canAssign($id, $section))) {
                return $form($request, $response->withStatus(422), $args, $submitted);
            }

            // EN: Preserve existing metadata for older clients and validate posted destinations before saving.
            // PT: Preserva os metadados de clientes antigos e valida destinos enviados antes de gravar.
            if ($contentType === 'article' && $kind !== null) {
                $validGuides = array_column($articleEditorial->publishedGuides($id), 'page_id');
                if (!is_string($kind) || !in_array($kind, ['news', 'guide'], true) || !is_string($guide)
                    || ($guide !== '' && ($kind !== 'news' || !in_array($guide, $validGuides, true)))) {
                    return $form($request, $response->withStatus(422), $args, $submitted);
                }
            }

            if ($id === null) {
                $id = $editorial->create($title, $slug, $summary, '', '', '', $contentType);
            } else {
                $editorial->setContentType($id, $contentType);
                $editorial->updateLocalizedDraft($id, $language, $title, $summary, '', '');
            }
            if ($contentType === 'article' && isset($submitted['social_opt_out'])) {
                $social->setOptOut($id, $submitted['social_opt_out']);
            }
            if ($contentType === 'article' && is_string($kind)) {
                $articleEditorial->save($id, $kind, $guide === '' ? null : $guide);
            }
            if (is_array($blocks) || $tags !== []) {
                // Only the dedicated field can produce a tag block. Localized editors edit body blocks only.
                // Só o campo dedicado produz um bloco de hashtags. Editores de tradução alteram apenas blocos do corpo.
                $blocks = array_values(array_filter(is_array($blocks) ? $blocks : [],
                    static fn ($block): bool => ($block['type'] ?? null) !== ArticleTags::BLOCK));
                if ($tags !== []) {
                    $blocks[] = ['type' => ArticleTags::BLOCK, 'data' => ['tags' => $tags]];
                }
                $editorial->replaceDraftBlocks($id, $language, $blocks);
            }

            if ($contentType === 'article' && is_string($section)) {
                try {
                    $sections->assign($id, $section);
                } catch (InvalidArgumentException $error) {
                    // If the section was blocked during the save, keep the draft and its previous classification.
                    // Se a editoria foi bloqueada durante a gravação, preserva o rascunho e sua classificação anterior.
                    return $response->withHeader('Location', $editPath($id).'?section_error=1')->withStatus(303);
                }
            }

            return $response->withHeader('Location', isset($args['language']) ? $editPath($id) : '/admin')->withStatus(302);
        };

        $app->get('/admin/pages/new', $form);
        $app->get('/admin/pages/{id}/edit', $form);
        $app->get('/admin/pages/{id}/{language:pt|en|es}/edit', $form);
        $app->post('/admin/pages', $save);
        $app->post('/admin/pages/{id}', $save);
        $app->post('/admin/pages/{id}/{language:pt|en|es}', $save);
    }
}
