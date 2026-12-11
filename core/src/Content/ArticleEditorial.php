<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Content;

use InvalidArgumentException;
use PDO;

/**
 * EN: Classify articles independently of their localized immutable revisions.
 * PT: Classifica artigos independentemente das revisões localizadas imutáveis.
 */
final class ArticleEditorial
{
    public function __construct(private readonly PDO $db) {}

    public function get(string $pageId): array
    {
        $query = $this->db->prepare('SELECT kind, related_guide_id FROM article_editorial WHERE page_id = ?');
        $query->execute([$pageId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row ? $row + ['classified' => true] : ['kind' => 'news', 'related_guide_id' => null, 'classified' => false];
    }

    public function publishedGuides(?string $except = null): array
    {
        // EN: Offer only published guides; drafts and the current page are not valid destinations.
        // PT: Oferece apenas guias publicados; rascunhos e a página atual não são destinos válidos.
        $query = $this->db->prepare("SELECT e.page_id, r.title FROM article_editorial e JOIN page_localizations l ON l.page_id=e.page_id AND l.language_code='pt' JOIN page_revisions r ON r.id=l.published_revision_id AND r.status='published' WHERE e.kind='guide' AND (:except IS NULL OR e.page_id<>:except) ORDER BY r.title");
        $query->execute(['except' => $except]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function save(string $pageId, string $kind, ?string $guideId = null): void
    {
        // EN: Refuse self-links, non-articles and guides that are not explicitly classified.
        // PT: Recusa autorreferências, páginas que não são artigos e guias sem classificação explícita.
        if (!in_array($kind, ['news', 'guide'], true) || ($kind === 'guide' && $guideId !== null) || $guideId === $pageId) {
            throw new InvalidArgumentException('invalid_editorial_metadata');
        }
        $check = $this->db->prepare("SELECT 1 FROM page_metadata WHERE page_id = ? AND content_type = 'article'");
        $check->execute([$pageId]);
        if (!$check->fetchColumn()) throw new InvalidArgumentException('invalid_article');
        if ($guideId !== null) {
            $check = $this->db->prepare("SELECT 1 FROM article_editorial e JOIN page_metadata m ON m.page_id=e.page_id WHERE e.page_id=? AND e.kind='guide' AND m.content_type='article'");
            $check->execute([$guideId]);
            if (!$check->fetchColumn()) throw new InvalidArgumentException('invalid_guide');
        }
        $query = $this->db->prepare('INSERT INTO article_editorial(page_id, kind, related_guide_id) VALUES(?, ?, ?) ON CONFLICT(page_id) DO UPDATE SET kind=excluded.kind, related_guide_id=excluded.related_guide_id');
        $query->execute([$pageId, $kind, $guideId]);
    }
}
