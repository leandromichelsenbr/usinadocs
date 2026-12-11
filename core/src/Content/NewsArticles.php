<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Content;

use PDO;

/**
 * EN: Read model for the optional news homepage (USINADOCS_NEWS_HOME=1). It lists
 * published articles for the reader's language, newest first, optionally limited
 * to one editorial section or hashtag. It only reads: publication, sections, covers and
 * alerts are managed by their own services.
 *
 * PT: Modelo de leitura da página inicial de notícias opcional
 * (USINADOCS_NEWS_HOME=1). Lista os artigos publicados no idioma do leitor, do
 * mais recente para o mais antigo, opcionalmente restritos a uma editoria. Só faz
 * leitura: publicação, editorias, capas e alertas são mantidos por seus próprios
 * serviços.
 */
final class NewsArticles
{
    public function __construct(private readonly PDO $database)
    {
    }

    public function latest(int $limit, ?string $section = null, string $language = 'pt', ?string $tag = null, int $offset = 0, ?string $kind = null, array $exclude = [], array $profileSections = [], bool $featuredFirst = false): array
    {
        // The localization points to the revision that readers can see. Joining
        // through that pointer keeps drafts out of the homepage and section lists.
        // A translation never changes the article's sort order, and its cover is shared across editions.
        // A tradução não muda a ordem do artigo, e a capa é compartilhada por todas as edições.
        // Return the stable page ID so the home can load metrics for all displayed editions together.
        // Retorna o ID estável da página para a home buscar as métricas das edições exibidas em conjunto.
        // The shared alert flag is available for any translation shown in the card.
        // O alerta compartilhado fica disponível para qualquer tradução exibida na chamada.
        // Apply the same article-wide visibility rule in every homepage list.
        // Aplica a mesma regra de visibilidade por artigo a todas as listas da página principal.
        // A blocked section stops labeling or grouping its articles. The latest list still includes them.
        // A editoria bloqueada deixa de rotular ou agrupar artigos. Eles continuam na lista de últimas matérias.
        // Read hashtags from the public Portuguese snapshot, including when a card links to a translation.
        // Lê as hashtags da versão pública em português, inclusive quando a chamada aponta para uma tradução.
        // EN: Exclude stable page IDs before LIMIT so section lists can fill without repeating the homepage.
        // PT: Exclui IDs estáveis antes do LIMIT para preencher as editorias sem repetir a página inicial.
        $exclude = array_values(array_unique(array_filter($exclude, 'is_string')));
        $excludedSql = '';
        // EN: Named placeholders are used elsewhere, so exclusion IDs are safely quoted by PDO.
        // PT: Os demais parâmetros têm nomes; portanto, os IDs excluídos são escapados com segurança pelo PDO.
        if ($exclude !== []) {
            $excludedSql = ' AND pl.page_id NOT IN ('.implode(',', array_map($this->database->quote(...), $exclude)).')';
        }
        // EN: Profiles are section sets, applied before pagination and de-duplication.
        // PT: Perfis são conjuntos de editorias, aplicados antes da paginação e da remoção de duplicatas.
        $profileSections = array_values(array_unique(array_filter($profileSections, 'is_string')));
        $profileSql = $profileSections === [] ? '' : ' AND s.slug IN ('.implode(',', array_map($this->database->quote(...), $profileSections)).')';
        $statement = $this->database->prepare(
            "SELECT pl.page_id, CASE WHEN translated.id IS NULL THEN pl.slug ELSE localized.slug END AS slug,
                 COALESCE(translated.title, r.title) AS title,
                 COALESCE(translated.summary, r.summary) AS summary,
                 COALESCE(translated.language_code, pl.language_code) AS language,
                 r.published_at, s.slug AS section, c.media_id AS cover_media_id, (alert.page_id IS NOT NULL) AS is_critical,
                 COALESCE(ae.kind, 'news') AS editorial_kind,
                 (SELECT group_concat(json_extract(bt.data, '$.body'), ' ') FROM blocks bt WHERE bt.page_revision_id = COALESCE(translated.id, r.id) AND bt.type = 'text') AS reading_text,
                 (SELECT b.data FROM blocks b WHERE b.page_revision_id = r.id AND b.type = 'article_tags'
                   ORDER BY b.position LIMIT 1) AS tags_json
             FROM page_localizations pl
             JOIN page_revisions r ON r.id = pl.published_revision_id
             LEFT JOIN page_localizations localized ON localized.page_id = pl.page_id AND localized.language_code = :language
             LEFT JOIN page_revisions translated ON translated.id = localized.published_revision_id AND translated.status = 'published'
             JOIN page_metadata m ON m.page_id = pl.page_id
             LEFT JOIN article_editorial ae ON ae.page_id = pl.page_id
             LEFT JOIN article_section_assignments a ON a.page_id = pl.page_id
             LEFT JOIN editorial_sections s ON s.slug = a.section_slug AND s.blocked = 0
             LEFT JOIN page_covers c ON c.page_id = pl.page_id
             LEFT JOIN page_alerts alert ON alert.page_id = pl.page_id
             WHERE pl.language_code = 'pt' AND r.status = 'published'
                 AND m.content_type = 'article' AND pl.page_id <> 'page-welcome'
                 AND NOT EXISTS (SELECT 1 FROM hidden_articles h WHERE h.page_id = pl.page_id)
                 AND (:section IS NULL OR s.slug = :section)
                 AND (:kind IS NULL OR COALESCE(ae.kind, 'news') = :kind)
                 AND (:tag IS NULL OR EXISTS (
                     SELECT 1 FROM json_each(tags_json, '$.tags') AS entry
                     WHERE CASE WHEN entry.type = 'object' THEN json_extract(entry.value, '$.key') END = :tag
                 ))
             ". $excludedSql . $profileSql ."
             ORDER BY CASE WHEN :featured_first = 1 AND pl.page_id = (SELECT page_id FROM news_featured_article WHERE singleton=1) THEN 0 ELSE 1 END, r.published_at DESC, pl.slug ASC
             LIMIT :limit OFFSET :offset"
        );
        $statement->bindValue('featured_first', $featuredFirst ? 1 : 0, PDO::PARAM_INT);
        $statement->bindValue('language', $language, PDO::PARAM_STR);
        $statement->bindValue('kind', $kind, $kind === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue('section', $section, $section === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue('tag', $tag, $tag === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return array_map(static function (array $article): array {
            // EN: Estimate from the displayed edition's prose, including the Portuguese fallback.
            // PT: Estima pelo texto da edição exibida, inclusive quando recorre ao português.
            $words = preg_match_all('/[\p{L}\p{N}]+/u', (string) ($article['reading_text'] ?? ''));
            $article['reading_minutes'] = max(1, (int) ceil(($words ?: 0) / 200));
            unset($article['reading_text']);
            $article['tags'] = ArticleTags::fromData(json_decode((string) $article['tags_json'], true));
            unset($article['tags_json']);
            return $article;
        }, $statement->fetchAll(PDO::FETCH_ASSOC));
    }

}
