-- Keep the original queue and its unique delivery key so deployments never requeue historical posts.
-- Preserva a fila original e sua chave única para que a implantação nunca reenfileire publicações antigas.
CREATE TABLE IF NOT EXISTS social_posts (
    article_id TEXT NOT NULL,
    network TEXT NOT NULL CHECK(network IN ('facebook','linkedin')),
    status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','sent','error','skipped')),
    remote_id TEXT, remote_url TEXT, error_message TEXT,
    attempts INTEGER NOT NULL DEFAULT 0 CHECK(attempts BETWEEN 0 AND 3),
    next_attempt_at INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(article_id,network),
    FOREIGN KEY(article_id,network) REFERENCES social_deliveries(page_id,network) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS social_article_opt_out (
    article_id TEXT PRIMARY KEY REFERENCES pages(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS social_oauth_tokens (
    network TEXT PRIMARY KEY CHECK(network = 'linkedin'),
    encrypted_token TEXT NOT NULL,
    expires_at INTEGER NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS social_connections (
    network TEXT PRIMARY KEY CHECK(network IN ('linkedin','facebook')),
    status TEXT NOT NULL,
    expires_at INTEGER,
    checked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- An idempotent projection preserves earlier success, rejection and ambiguity without guessing remote IDs.
-- Uma projeção idempotente preserva sucessos, recusas e incertezas anteriores sem inventar IDs remotos.
INSERT OR IGNORE INTO social_posts(article_id,network,status,error_message,created_at)
SELECT page_id,network,CASE state WHEN 'sent' THEN 'sent' WHEN 'pending' THEN 'pending' ELSE 'error' END,
    CASE state WHEN 'unconfirmed' THEN 'delivery_uncertain' WHEN 'rejected' THEN 'provider_rejected' END,queued_at
FROM social_deliveries;
CREATE TRIGGER IF NOT EXISTS register_company_social_post
AFTER INSERT ON social_deliveries
BEGIN
    INSERT OR IGNORE INTO social_posts(article_id,network,status,error_message,created_at)
    SELECT NEW.page_id,NEW.network,
        CASE WHEN EXISTS(SELECT 1 FROM social_article_opt_out WHERE article_id=NEW.page_id) THEN 'skipped' ELSE 'pending' END,
        CASE WHEN EXISTS(SELECT 1 FROM social_article_opt_out WHERE article_id=NEW.page_id) THEN 'opted_out' END,
        NEW.queued_at;
END;
CREATE INDEX IF NOT EXISTS social_posts_due ON social_posts(network,status,next_attempt_at);
