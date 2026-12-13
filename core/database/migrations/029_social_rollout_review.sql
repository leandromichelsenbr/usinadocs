-- Hold the initial backlog once: installing a valid token must not broadcast old articles.
-- Retém a fila inicial uma vez: instalar um token válido não deve divulgar matérias antigas em lote.
CREATE TABLE IF NOT EXISTS social_rollout_checkpoint (
    name TEXT PRIMARY KEY
);
SAVEPOINT social_backlog_rollout;
UPDATE social_posts
SET status='error', error_message='rollout_review', updated_at=CURRENT_TIMESTAMP
WHERE status='pending' AND NOT EXISTS (
    SELECT 1 FROM social_rollout_checkpoint WHERE name='company_only_launch'
);
UPDATE social_deliveries AS d
SET state='rejected'
WHERE state='pending' AND NOT EXISTS (
    SELECT 1 FROM social_rollout_checkpoint WHERE name='company_only_launch'
) AND EXISTS (
    SELECT 1 FROM social_posts s WHERE s.article_id=d.page_id AND s.network=d.network AND s.error_message='rollout_review'
);
INSERT OR IGNORE INTO social_rollout_checkpoint(name) VALUES('company_only_launch');
RELEASE social_backlog_rollout;
