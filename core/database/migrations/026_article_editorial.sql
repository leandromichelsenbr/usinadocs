-- EN: Keep editorial classification separate from published revisions and preserve legacy articles as news.
-- PT: Mantém a classificação editorial separada das revisões publicadas e preserva artigos antigos como notícias.
CREATE TABLE IF NOT EXISTS article_editorial (
    page_id TEXT PRIMARY KEY REFERENCES pages(id) ON DELETE CASCADE,
    kind TEXT NOT NULL CHECK (kind IN ('news', 'guide')),
    related_guide_id TEXT REFERENCES pages(id) ON DELETE SET NULL,
    CHECK (related_guide_id IS NULL OR related_guide_id <> page_id)
);
CREATE INDEX IF NOT EXISTS article_editorial_kind ON article_editorial(kind);
