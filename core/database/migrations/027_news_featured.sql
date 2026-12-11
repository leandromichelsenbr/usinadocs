-- EN: One optional editorial selection per installation; deletion of a page clears the choice.
-- PT: Uma escolha editorial opcional por instalação; excluir a página limpa a seleção.
CREATE TABLE IF NOT EXISTS news_featured_article (
    singleton INTEGER PRIMARY KEY CHECK (singleton = 1),
    page_id TEXT NOT NULL REFERENCES pages(id) ON DELETE CASCADE
);
