<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Social;

use PDO;

final class SocialPublication
{
    public const NETWORKS = ['linkedin' => 'LinkedIn', 'facebook' => 'Facebook'];

    public function __construct(private readonly PDO $db)
    {
    }

    public function channels(): array
    {
        return $this->db->query('SELECT c.network, c.language_code, c.enabled, d.destination_id
            FROM social_channels c LEFT JOIN social_destinations d ON d.network = c.network')
            ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }

    public function saveChannel(string $network, string $language, bool $enabled, ?string $destination = null): void
    {
        // Change the enable flag and its destination together so the worker sees one consistent setting.
        // Altera a ativação e o destino juntos para que o processo de envio veja uma configuração consistente.
        $this->db->beginTransaction();
        try {
            $save = $this->db->prepare('INSERT INTO social_channels (network, language_code, enabled)
                VALUES (:network, :language, :enabled) ON CONFLICT(network) DO UPDATE
                SET language_code = excluded.language_code, enabled = excluded.enabled');
            $save->execute(['network' => $network, 'language' => $language, 'enabled' => (int) $enabled]);
            if ($destination !== null) {
                $saveDestination = $this->db->prepare('INSERT INTO social_destinations (network, destination_id)
                    VALUES (?, ?) ON CONFLICT(network) DO UPDATE SET destination_id = excluded.destination_id');
                $saveDestination->execute([$network, $destination]);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function recent(): array
    {
        return $this->db->query('SELECT d.*, s.status AS post_status, s.attempts,s.remote_url,s.error_message,
            (h.article_id IS NOT NULL) AS legacy_held, COALESCE(r.title, l.slug, d.page_id) AS title
            FROM social_deliveries d
            LEFT JOIN social_posts s ON s.article_id=d.page_id AND s.network=d.network
            LEFT JOIN social_legacy_holds h ON h.article_id=d.page_id AND h.network=d.network
            LEFT JOIN page_localizations l ON l.page_id = d.page_id AND l.language_code = d.language_code
            LEFT JOIN page_revisions r ON r.id = l.published_revision_id
            ORDER BY d.queued_at DESC, d.rowid DESC LIMIT 25')->fetchAll();
    }

    public function pending(string $network): array
    {
        // Read the current public edition so corrections made before the worker runs are reflected in the post.
        // Lê a edição pública atual para que correções feitas antes do envio apareçam no anúncio.
        $query = $this->db->prepare("SELECT d.page_id, d.language_code, l.slug, r.title, r.summary
            FROM social_deliveries d
            JOIN social_posts s ON s.article_id=d.page_id AND s.network=d.network AND s.status='pending' AND s.next_attempt_at<=CAST(strftime('%s','now') AS INTEGER)
            JOIN social_channels c ON c.network = d.network AND c.enabled = 1
            JOIN page_localizations l ON l.page_id = d.page_id AND l.language_code = d.language_code
            JOIN page_revisions r ON r.id = l.published_revision_id AND r.status = 'published'
            JOIN page_metadata m ON m.page_id = d.page_id AND m.content_type = 'article'
            WHERE d.network = :network AND d.state = 'pending'
                AND NOT EXISTS (SELECT 1 FROM social_legacy_holds h WHERE h.article_id=d.page_id AND h.network=d.network)
                AND NOT EXISTS (SELECT 1 FROM hidden_articles WHERE page_id = d.page_id)
            ORDER BY d.queued_at, d.rowid LIMIT 5");
        $query->execute(['network' => $network]);
        return $query->fetchAll();
    }

    /**
     * Editorial preference applies to the whole article. It never removes historical posts.
     * A preferência editorial vale para todo o artigo e nunca remove o histórico de envios.
     */
    public function optedOut(string $page): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM social_article_opt_out WHERE article_id=?');
        $query->execute([$page]);
        return (bool) $query->fetchColumn();
    }

    public function setOptOut(string $page, bool $disabled): void
    {
        $this->db->beginTransaction();
        try {
            $flag = $this->db->prepare($disabled ? 'INSERT OR IGNORE INTO social_article_opt_out(article_id) VALUES(?)'
                : 'DELETE FROM social_article_opt_out WHERE article_id=?');
            $flag->execute([$page]);
            if ($disabled) {
                $skip = $this->db->prepare("UPDATE social_posts SET status='skipped',error_message='opted_out',
                    updated_at=CURRENT_TIMESTAMP WHERE article_id=? AND status='pending'");
                $skip->execute([$page]);
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function connectionStates(): array
    {
        return $this->db->query('SELECT network,status,expires_at,checked_at FROM social_connections')->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
    }

    public function connectionCheckDue(string $network): bool
    {
        $query = $this->db->prepare("SELECT 1 FROM social_connections WHERE network=? AND checked_at > datetime('now','-30 minutes')");
        $query->execute([$network]);
        return !$query->fetchColumn();
    }

    public function recordConnection(string $network, string $status, ?int $expiresAt = null): void
    {
        $query = $this->db->prepare("INSERT INTO social_connections (network,status,expires_at) VALUES (?,?,?)
            ON CONFLICT(network) DO UPDATE SET status=excluded.status, expires_at=excluded.expires_at, checked_at=CURRENT_TIMESTAMP
            WHERE social_connections.status<>excluded.status OR social_connections.expires_at IS NOT excluded.expires_at
            OR social_connections.checked_at <= datetime('now','-30 minutes')");
        $query->execute([$network,$status,$expiresAt]);
    }

    public function holdForApproval(): void
    {
        $this->db->exec("UPDATE social_posts SET error_message='pending_approval',updated_at=CURRENT_TIMESTAMP
            WHERE network='linkedin' AND status='pending' AND error_message IS NOT 'pending_approval'");
    }

    public function claim(string $page, string $network, ?string $configuredDestination = null): bool
    {
        // Record the claim and attempt before I/O. A crash after sending is never retried automatically.
        // Grava a reserva e a tentativa antes da rede. Uma falha depois do envio nunca dispara outra postagem.
        $this->db->beginTransaction();
        try {
            $claim = $this->db->prepare("UPDATE social_deliveries AS d SET state='unconfirmed', http_status=NULL
                WHERE page_id=:page AND network=:network AND state='pending'
                AND EXISTS (SELECT 1 FROM social_channels c WHERE c.network=d.network AND c.enabled=1)
                AND (SELECT destination_id FROM social_destinations WHERE network=d.network) IS :destination
                AND NOT EXISTS (SELECT 1 FROM hidden_articles WHERE page_id=d.page_id)
                AND NOT EXISTS (SELECT 1 FROM social_article_opt_out WHERE article_id=d.page_id)
                AND NOT EXISTS (SELECT 1 FROM social_legacy_holds h WHERE h.article_id=d.page_id AND h.network=d.network)
                AND EXISTS (SELECT 1 FROM page_metadata m WHERE m.page_id=d.page_id AND m.content_type='article')
                AND EXISTS (SELECT 1 FROM social_posts s WHERE s.article_id=d.page_id AND s.network=d.network
                    AND s.status='pending' AND s.attempts<3 AND s.next_attempt_at<=CAST(strftime('%s','now') AS INTEGER))");
            $claim->execute(['page'=>$page,'network'=>$network,'destination'=>$configuredDestination]);
            if ($claim->rowCount() !== 1) {
                $this->db->commit();
                return false;
            }
            $attempt = $this->db->prepare("UPDATE social_posts SET attempts=attempts+1,status='error',error_message='delivery_uncertain',
                updated_at=CURRENT_TIMESTAMP WHERE article_id=? AND network=?");
            $attempt->execute([$page,$network]);
            $this->db->commit();
            return true;
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function finish(string $page, string $network, array $result): void
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT attempts FROM social_posts WHERE article_id=? AND network=?');
            $query->execute([$page,$network]);
            $attempts = (int) $query->fetchColumn();
            $state = $result['ok'] ? 'sent' : ($result['uncertain'] ? 'unconfirmed' : 'rejected');
            $retry = $state === 'rejected' && $result['retryable'] && $attempts < 3;
            if ($retry) $state = 'pending';
            $done = $this->db->prepare("UPDATE social_deliveries SET state=? WHERE page_id=? AND network=? AND state='unconfirmed'");
            $done->execute([$state,$page,$network]);
            // Only machine-defined identifiers/errors are stored, never the provider's body.
            // Guarda apenas identificadores e erros definidos pela aplicação, nunca o corpo do provedor.
            if ($done->rowCount() === 1) {
                $record = $this->db->prepare('UPDATE social_posts SET status=?,remote_id=?,remote_url=?,error_message=?,
                    next_attempt_at=?,updated_at=CURRENT_TIMESTAMP WHERE article_id=? AND network=?');
                $record->execute([$state === 'sent' ? 'sent' : ($retry ? 'pending' : 'error'),
                    $result['remote_id'],$result['url'],$result['error'],$retry ? time()+60*(2**max(0,$attempts-1)) : 0,$page,$network]);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function retryRejected(string $page, string $network): void
    {
        // Only normal provider denials can be retried. A historical hold is a separate editorial decision.
        // Só recusas normais do provedor podem ser reenviadas. A retenção histórica é uma decisão editorial separada.
        $this->db->beginTransaction();
        try {
            $retry = $this->db->prepare("UPDATE social_deliveries AS d SET state='pending',http_status=NULL
                WHERE page_id=? AND network=? AND state='rejected'
                AND NOT EXISTS (SELECT 1 FROM social_article_opt_out WHERE article_id=d.page_id)
                AND NOT EXISTS (SELECT 1 FROM social_legacy_holds h WHERE h.article_id=d.page_id AND h.network=d.network)
                AND EXISTS(SELECT 1 FROM social_posts s WHERE s.article_id=d.page_id AND s.network=d.network
                    AND s.status='error' AND s.error_message IS NOT 'rollout_review')");
            $retry->execute([$page,$network]);
            if ($retry->rowCount() === 1) {
                $reset=$this->db->prepare("UPDATE social_posts SET status='pending',attempts=0,next_attempt_at=0,error_message=NULL,
                    updated_at=CURRENT_TIMESTAMP WHERE article_id=? AND network=?");
                $reset->execute([$page,$network]);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
