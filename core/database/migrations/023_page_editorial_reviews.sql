-- Record when editors last confirmed a page's content, separately from technical publication timestamps.
-- Republishing a typo fix updates the revision date but must not claim that the content was reviewed again.
-- Registra quando os editores confirmaram o conteúdo da página pela última vez, separado dos horários técnicos de publicação.
-- Republicar uma correção de digitação atualiza a data da revisão, mas não pode afirmar que o conteúdo foi revisado de novo.
CREATE TABLE IF NOT EXISTS page_editorial_reviews (
    page_id TEXT PRIMARY KEY REFERENCES pages(id) ON DELETE CASCADE,
    reviewed_at TEXT NOT NULL
);
