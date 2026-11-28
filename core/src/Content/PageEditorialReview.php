<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Content;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

/**
 * The public "last editorial review" date of a page, shared by its editions.
 *
 * The creation date shown to readers is derived from the first published revision, which is immutable,
 * so it can never be overwritten. The review date is different: it changes only when an editor
 * explicitly records that the content, examples, references and translations were checked again.
 *
 * A data pública da "última revisão editorial" de uma página, compartilhada pelas edições.
 *
 * A data de criação exibida ao leitor vem da primeira revisão publicada, que é imutável,
 * por isso nunca pode ser sobrescrita. A data de revisão é diferente: só muda quando um editor
 * registra explicitamente que conteúdo, exemplos, referências e traduções foram conferidos novamente.
 */
final class PageEditorialReview
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function of(string $pageId): ?string
    {
        $query = $this->db->prepare('SELECT reviewed_at FROM page_editorial_reviews WHERE page_id = ?');
        $query->execute([$pageId]);
        $reviewedAt = $query->fetchColumn();

        return is_string($reviewedAt) ? $reviewedAt : null;
    }

    public function record(string $pageId, ?string $reviewedAt = null): void
    {
        // A review attests published content, so a page that readers cannot see yet cannot be marked reviewed.
        // Uma revisão atesta conteúdo publicado, então uma página que o leitor ainda não vê não pode ser marcada como revisada.
        $published = $this->db->prepare('SELECT 1 FROM page_localizations WHERE page_id = ? AND published_revision_id IS NOT NULL');
        $published->execute([$pageId]);
        if (!$published->fetchColumn()) {
            throw new InvalidArgumentException('A revisão editorial exige uma edição publicada.');
        }

        $reviewedAt ??= gmdate('c');
        if (!self::isTimestamp($reviewedAt)) {
            throw new InvalidArgumentException('Data de revisão editorial inválida.');
        }

        // Store UTC in ISO 8601 like the other timestamps; templates convert to the site time zone.
        // Grava em UTC no formato ISO 8601, como os demais horários; os templates convertem para o fuso do site.
        $utc = (new DateTimeImmutable($reviewedAt))->setTimezone(new DateTimeZone('UTC'))->format('c');
        $this->db->prepare(
            'INSERT INTO page_editorial_reviews (page_id, reviewed_at) VALUES (:page, :at)
             ON CONFLICT(page_id) DO UPDATE SET reviewed_at = excluded.reviewed_at'
        )->execute(['page' => $pageId, 'at' => $utc]);
    }

    public function clear(string $pageId): void
    {
        $this->db->prepare('DELETE FROM page_editorial_reviews WHERE page_id = ?')->execute([$pageId]);
    }

    public static function isTimestamp(mixed $value): bool
    {
        // Accept only full ISO 8601 date-times with an explicit offset, so imports cannot shift dates silently.
        // Aceita somente data e hora ISO 8601 completas com fuso explícito, para que importações não desloquem datas em silêncio.
        return is_string($value)
            && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $value) === 1
            && DateTimeImmutable::createFromFormat(DATE_ATOM, preg_replace('/\.\d+/', '', str_replace('Z', '+00:00', $value))) !== false;
    }
}
