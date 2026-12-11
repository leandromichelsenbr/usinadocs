<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Presentation;

/**
 * Search metadata for a published page (P6): canonical URL, reciprocal hreflang alternates with x-default,
 * and JSON-LD built only from data the reader can see on the page (title, summary, visible dates, visible
 * authors, site name and the cover already used for link previews). Nothing hidden is announced to search engines.
 *
 * Metadados de busca de uma página publicada (P6): URL canônica, alternativas hreflang recíprocas com x-default
 * e JSON-LD montado só com dados que o leitor vê na página (título, resumo, datas visíveis, autores visíveis,
 * nome do site e a capa já usada nas prévias de link). Nada oculto é anunciado aos buscadores.
 */
final class PageSeo
{
    /** The original edition is Portuguese, so it is the default for readers of other languages. / A edição original é a portuguesa, por isso é a padrão para leitores de outros idiomas. */
    private const DEFAULT_LANGUAGE = 'pt';

    public static function build(array $page, string $origin, string $siteName, ?string $image = null): array
    {
        $canonical = self::url($origin, (string) $page['language_code'], (string) $page['slug']);

        // Every edition lists itself and the same siblings, exactly like the sitemap, so the set is reciprocal.
        // Toda edição lista a si mesma e as mesmas irmãs, exatamente como o sitemap, para o conjunto ser recíproco.
        $alternates = [];
        foreach ($page['translations'] ?? [] as $translation) {
            $alternates[(string) $translation['language_code']] = self::url($origin, (string) $translation['language_code'], (string) $translation['slug']);
        }
        if (count($alternates) > 1) {
            $alternates['x-default'] = $alternates[self::DEFAULT_LANGUAGE] ?? reset($alternates);
        } else {
            $alternates = [];
        }

        $article = ($page['content_type'] ?? '') === 'article';
        $data = [
            '@context' => 'https://schema.org',
            '@type' => $article ? (empty($page['editorial_classified']) ? 'Article' : (($page['editorial_kind'] ?? 'news') === 'guide' ? 'TechArticle' : 'NewsArticle')) : 'TechArticle',
            'headline' => (string) $page['title'],
            'url' => $canonical,
            'mainEntityOfPage' => $canonical,
            'inLanguage' => (string) $page['language_code'],
        ];
        if (trim((string) ($page['summary'] ?? '')) !== '') {
            $data['description'] = (string) $page['summary'];
        }
        // Dates mirror what the page shows: creation, plus the latest visible change. Articles show their last
        // update; other types show only an explicit editorial review, so a technical republish is not a modification.
        // As datas espelham o que a página mostra: a criação e a alteração visível mais recente. Artigos mostram a
        // última atualização; os demais tipos mostram só a revisão editorial explícita, então republicar não conta.
        $first = $page['first_published_at'] ?? null;
        if (is_string($first) && $first !== '') {
            $data['datePublished'] = $first;
        }
        $changes = array_filter([
            $article && ($page['published_at'] ?? null) !== $first ? ($page['published_at'] ?? null) : null,
            $page['editorial_reviewed_at'] ?? null,
        ], static fn (mixed $date): bool => is_string($date) && $date !== '');
        if ($changes !== []) {
            usort($changes, static fn (string $a, string $b): int => strtotime($b) <=> strtotime($a));
            $data['dateModified'] = $changes[0];
        }
        $authors = array_map(static fn (array $author): array => [
            '@type' => 'Person', 'name' => (string) $author['name'],
            'url' => self::url($origin, (string) $page['language_code'], 'autor-'.$author['slug']),
        ], $article ? ($page['authors'] ?? []) : []);
        if ($authors !== []) {
            $data['author'] = $authors;
        }
        $data['publisher'] = ['@type' => 'Organization', 'name' => $siteName, 'url' => $origin.'/'];
        if ($image !== null) {
            $data['image'] = $image;
        }

        // The trail matches the page header: the site name links home, and the title is the current page.
        // A trilha corresponde ao cabeçalho: o nome do site leva ao início, e o título é a página atual.
        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => $siteName, 'item' => $origin.'/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => (string) $page['title'], 'item' => $canonical],
            ],
        ];

        return [
            'canonical' => $canonical,
            'alternates' => $alternates,
            // HEX flags keep "</script>" and similar sequences inert inside the script element.
            // As opções HEX mantêm "</script>" e sequências semelhantes inofensivas dentro do elemento script.
            'json_ld' => json_encode([$data, $breadcrumb], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        ];
    }

    private static function url(string $origin, string $language, string $slug): string
    {
        return $origin.'/'.$language.'/p/'.rawurlencode($slug);
    }
}
