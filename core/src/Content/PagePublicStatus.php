<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Content;

use InvalidArgumentException;
use PDO;

/**
 * Reader-facing status of a page, shared by its Portuguese, English and Spanish editions.
 *
 * "published" means the content was checked and released as an editorial reference;
 * "review" means it is usable but still awaits confirmation, so readers see a caution notice;
 * "soon" means the subject is planned and the page is not yet a usable reference.
 * This status never changes revisions: a page under review is still served from its published revision.
 *
 * Situação pública de uma página, compartilhada pelas edições em português, inglês e espanhol.
 *
 * "published" significa conteúdo conferido e liberado como referência editorial;
 * "review" significa conteúdo utilizável que ainda aguarda confirmação, por isso o leitor vê um aviso de cautela;
 * "soon" significa assunto planejado, cuja página ainda não é uma referência utilizável.
 * Esta situação nunca altera revisões: uma página em revisão continua servida pela sua revisão publicada.
 */
final class PagePublicStatus
{
    public const PUBLISHED = 'published';
    public const REVIEW = 'review';
    public const SOON = 'soon';
    public const STATES = [self::PUBLISHED, self::REVIEW, self::SOON];

    public function __construct(private readonly PDO $db)
    {
    }

    public static function isValid(mixed $status): bool
    {
        return is_string($status) && in_array($status, self::STATES, true);
    }

    public function of(string $pageId): string
    {
        // Only non-default states are stored, so a page without a row is published.
        // Somente estados diferentes do padrão são gravados; uma página sem linha está publicada.
        $query = $this->db->prepare('SELECT status FROM page_public_status WHERE page_id = ?');
        $query->execute([$pageId]);
        $status = $query->fetchColumn();

        return is_string($status) ? $status : self::PUBLISHED;
    }

    public function set(string $pageId, string $status): void
    {
        // Validate before writing so an invalid value never reaches the database CHECK as a server error.
        // Valida antes de gravar para que um valor inválido nunca chegue ao CHECK do banco como erro do servidor.
        if (!self::isValid($status)) {
            throw new InvalidArgumentException('Situação pública inválida.');
        }

        // Returning to "published" removes the row instead of storing the default, keeping one source of truth.
        // Voltar para "published" remove a linha em vez de gravar o padrão, mantendo uma única fonte de verdade.
        if ($status === self::PUBLISHED) {
            $this->db->prepare('DELETE FROM page_public_status WHERE page_id = ?')->execute([$pageId]);

            return;
        }

        // A repeated request leaves the same result, so double submissions are harmless.
        // Repetir a solicitação mantém o mesmo resultado, então envios duplicados são inofensivos.
        $this->db->prepare(
            'INSERT INTO page_public_status (page_id, status, updated_at) VALUES (:page, :status, :now)
             ON CONFLICT(page_id) DO UPDATE SET status = excluded.status, updated_at = excluded.updated_at'
        )->execute(['page' => $pageId, 'status' => $status, 'now' => gmdate('c')]);
    }
}
