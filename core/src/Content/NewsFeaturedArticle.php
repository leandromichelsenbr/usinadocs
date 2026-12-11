<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Content;

use InvalidArgumentException;
use PDO;

/** EN: The newsroom can pin one visible, published news article without changing its revisions.
 *  PT: A redação pode fixar uma notícia publicada e visível sem alterar suas revisões. */
final class NewsFeaturedArticle
{
    public function __construct(private readonly PDO $db) {}

    public function current(): ?string
    {
        $id = $this->db->query('SELECT page_id FROM news_featured_article WHERE singleton=1')->fetchColumn();
        return is_string($id) ? $id : null;
    }

    public function select(string $pageId): void
    {
        // EN: Drafts, hidden articles, guides and other content types cannot be featured.
        // PT: Rascunhos, artigos ocultos, guias e outros tipos de conteúdo não podem ser destacados.
        $q = $this->db->prepare("SELECT 1 FROM page_metadata m JOIN page_localizations l ON l.page_id=m.page_id AND l.language_code='pt' JOIN page_revisions r ON r.id=l.published_revision_id AND r.status='published' LEFT JOIN article_editorial e ON e.page_id=m.page_id WHERE m.page_id=? AND m.content_type='article' AND COALESCE(e.kind,'news')='news' AND NOT EXISTS (SELECT 1 FROM hidden_articles h WHERE h.page_id=m.page_id)");
        $q->execute([$pageId]);
        if (!$q->fetchColumn()) throw new InvalidArgumentException('not_a_published_news_article');
        $q = $this->db->prepare('INSERT INTO news_featured_article(singleton,page_id) VALUES(1,?) ON CONFLICT(singleton) DO UPDATE SET page_id=excluded.page_id');
        $q->execute([$pageId]);
    }

    public function clear(string $pageId): void
    {
        // EN: An old form cannot clear a different article selected by another editor.
        // PT: Um formulário antigo não pode remover outra matéria selecionada por outro editor.
        $q = $this->db->prepare('DELETE FROM news_featured_article WHERE singleton=1 AND page_id=?');
        $q->execute([$pageId]);
    }
}
