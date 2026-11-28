-- Record, per page, which sources were consulted, which checks were performed and what is still pending.
-- Sources and checks are JSON lists because their entries are always read and written together with the page.
-- Registra, por página, as fontes consultadas, as verificações realizadas e o que ainda está pendente.
-- Fontes e verificações são listas JSON porque suas entradas são sempre lidas e gravadas junto com a página.
CREATE TABLE IF NOT EXISTS page_evidence (
    page_id TEXT PRIMARY KEY REFERENCES pages(id) ON DELETE CASCADE,
    sources TEXT NOT NULL DEFAULT '[]',
    checks TEXT NOT NULL DEFAULT '[]',
    pending TEXT NOT NULL DEFAULT '',
    is_public INTEGER NOT NULL DEFAULT 0 CHECK (is_public IN (0, 1)),
    updated_at TEXT NOT NULL
);

-- Content types whose pages may only be marked "published" after a complete evidence record exists.
-- A missing row means no requirement, so existing installations keep their current behaviour.
-- Tipos de conteúdo cujas páginas só podem ser marcadas como "publicadas" depois de um registro de evidência completo.
-- A ausência de linha significa sem exigência, então as instalações existentes mantêm o comportamento atual.
CREATE TABLE IF NOT EXISTS content_type_evidence_requirements (
    content_type TEXT PRIMARY KEY
);
