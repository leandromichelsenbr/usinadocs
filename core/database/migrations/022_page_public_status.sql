-- Store the reader-facing status shared by every edition of a page, separate from draft/published revisions.
-- A missing row means "published", so existing pages keep their behaviour without a data migration.
-- Guarda a situação pública compartilhada por todas as edições de uma página, separada das revisões rascunho/publicada.
-- A ausência de linha significa "publicada", então as páginas existentes mantêm o comportamento sem migrar dados.
CREATE TABLE IF NOT EXISTS page_public_status (
    page_id TEXT PRIMARY KEY REFERENCES pages(id) ON DELETE CASCADE,
    status TEXT NOT NULL CHECK (status IN ('review', 'soon')),
    updated_at TEXT NOT NULL
);
