-- Remember when each content type started requiring evidence. Only pages created from that moment on must
-- have a complete record; older pages keep their status, as decided for the AdvPL Guide plan (2026-11-28).
-- Requirements switched on before this migration get the migration time, so no existing page is affected.
-- Guarda desde quando cada tipo de conteúdo exige evidência. Só páginas criadas a partir desse momento precisam
-- de registro completo; páginas anteriores mantêm a situação, como decidido no plano do AdvPL Guia (28/11/2026).
-- Exigências ligadas antes desta migração recebem o horário da migração, então nenhuma página existente é afetada.
CREATE TABLE IF NOT EXISTS content_type_evidence_requirement_since (
    content_type TEXT PRIMARY KEY,
    required_since TEXT NOT NULL
);

INSERT OR IGNORE INTO content_type_evidence_requirement_since (content_type, required_since)
SELECT content_type, strftime('%Y-%m-%dT%H:%M:%S+00:00', 'now') FROM content_type_evidence_requirements;
