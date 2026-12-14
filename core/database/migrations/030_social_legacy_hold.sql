-- Hold membership is independent of a mutable delivery error. Old provider errors also belong to
-- the historical queue if their creation predates the original rollout-review batch.
-- A retenção independe de um erro mutável. Recusas de provedores anteriores ao lote original
-- de revisão também pertencem à fila histórica.
CREATE TABLE IF NOT EXISTS social_legacy_holds (
    article_id TEXT NOT NULL,
    network TEXT NOT NULL,
    held_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(article_id,network),
    FOREIGN KEY(article_id,network) REFERENCES social_posts(article_id,network) ON DELETE CASCADE
);

SAVEPOINT social_legacy_hold;
WITH rollout AS (
    SELECT min(updated_at) AS boundary FROM social_posts WHERE error_message='rollout_review'
)
INSERT OR IGNORE INTO social_legacy_holds(article_id,network)
SELECT p.article_id,p.network
FROM social_posts p JOIN social_deliveries d ON d.page_id=p.article_id AND d.network=p.network
CROSS JOIN rollout
WHERE NOT EXISTS(SELECT 1 FROM social_rollout_checkpoint WHERE name='durable_legacy_hold')
    AND d.state IN ('pending','rejected')
    AND p.status IN ('pending','error')
    AND (p.error_message='rollout_review' OR p.created_at < rollout.boundary);

-- Move only an accidentally reopened historical delivery back to review, without erasing its history.
-- Devolve à revisão apenas uma entrega histórica reaberta, sem apagar seu histórico.
UPDATE social_posts AS p
SET status='error',error_message='rollout_review',updated_at=CURRENT_TIMESTAMP
WHERE p.status='pending' AND EXISTS(SELECT 1 FROM social_legacy_holds h
    WHERE h.article_id=p.article_id AND h.network=p.network)
AND EXISTS(SELECT 1 FROM social_deliveries d WHERE d.page_id=p.article_id AND d.network=p.network AND d.state='pending');
UPDATE social_deliveries AS d
SET state='rejected'
WHERE d.state='pending' AND EXISTS(SELECT 1 FROM social_legacy_holds h
    WHERE h.article_id=d.page_id AND h.network=d.network);
INSERT OR IGNORE INTO social_rollout_checkpoint(name) VALUES('durable_legacy_hold');
RELEASE social_legacy_hold;
