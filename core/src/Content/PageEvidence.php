<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Content;

use InvalidArgumentException;
use JsonException;
use PDO;

/**
 * Evidence record of a page: consulted sources, performed checks and pending work.
 *
 * The vocabulary is deliberately generic. "read" means the source was read, "built" that an example or
 * artifact was compiled or assembled, "executed" that it was run or applied, and "other" covers any area
 * (procedures, sciences, controlled documents). Keeping these apart prevents a documentary check from being
 * presented as an executed one, which is the main lesson inherited from the AdvPL Guide.
 *
 * Registro de evidência de uma página: fontes consultadas, verificações realizadas e pendências.
 *
 * O vocabulário é propositalmente genérico. "read" indica que a fonte foi lida, "built" que um exemplo ou
 * artefato foi compilado ou montado, "executed" que foi executado ou aplicado, e "other" cobre qualquer área
 * (procedimentos, ciências, documentos controlados). Separá-los impede que uma conferência documental seja
 * apresentada como execução, principal lição herdada do AdvPL Guia.
 */
final class PageEvidence
{
    public const CHECK_KINDS = ['read', 'built', 'executed', 'other'];
    public const CHECK_RESULTS = ['passed', 'partial', 'failed'];

    public function __construct(private readonly PDO $db)
    {
    }

    /** @return array{sources: list<array<string,string>>, checks: list<array<string,string>>, pending: string, public: bool, updated_at: string}|null */
    public function of(string $pageId): ?array
    {
        $query = $this->db->prepare('SELECT sources, checks, pending, is_public, updated_at FROM page_evidence WHERE page_id = ?');
        $query->execute([$pageId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        try {
            return [
                'sources' => json_decode((string) $row['sources'], true, 16, JSON_THROW_ON_ERROR),
                'checks' => json_decode((string) $row['checks'], true, 16, JSON_THROW_ON_ERROR),
                'pending' => (string) $row['pending'],
                'public' => (bool) $row['is_public'],
                'updated_at' => (string) $row['updated_at'],
            ];
        } catch (JsonException $exception) {
            // Corrupted evidence must surface as an error, never as an empty record that looks valid.
            // Evidência corrompida deve aparecer como erro, nunca como um registro vazio que pareça válido.
            throw new \RuntimeException('O registro de evidência da página está corrompido.', 0, $exception);
        }
    }

    /** @param array<string,mixed> $evidence */
    public function save(string $pageId, array $evidence): void
    {
        $clean = self::normalize($evidence);
        $this->db->prepare(
            'INSERT INTO page_evidence (page_id, sources, checks, pending, is_public, updated_at)
             VALUES (:page, :sources, :checks, :pending, :public, :now)
             ON CONFLICT(page_id) DO UPDATE SET sources = excluded.sources, checks = excluded.checks,
                 pending = excluded.pending, is_public = excluded.is_public, updated_at = excluded.updated_at'
        )->execute([
            'page' => $pageId,
            'sources' => json_encode($clean['sources'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'checks' => json_encode($clean['checks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'pending' => $clean['pending'],
            'public' => $clean['public'] ? 1 : 0,
            'now' => gmdate('c'),
        ]);
    }

    public function clear(string $pageId): void
    {
        $this->db->prepare('DELETE FROM page_evidence WHERE page_id = ?')->execute([$pageId]);
    }

    /**
     * Validate and trim an evidence record coming from a form or a content package.
     * Valida e apara um registro de evidência vindo de um formulário ou de um pacote de conteúdo.
     *
     * @param array<string,mixed> $evidence
     * @return array{sources: list<array<string,string>>, checks: list<array<string,string>>, pending: string, public: bool}
     */
    public static function normalize(array $evidence): array
    {
        $sources = [];
        foreach ((array) ($evidence['sources'] ?? []) as $source) {
            $source = array_map(static fn ($value): string => trim((string) $value), (array) $source);
            if (($source['title'] ?? '') === '') {
                throw new InvalidArgumentException('Toda fonte precisa de um título.');
            }
            $url = $source['url'] ?? '';
            // Only absolute web links are stored, so a reader is never sent to a script or relative path.
            // Somente links web absolutos são gravados, para que o leitor nunca seja levado a um script ou caminho relativo.
            if ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) {
                throw new InvalidArgumentException('O endereço da fonte deve começar com http:// ou https://.');
            }
            $consulted = $source['consulted_at'] ?? '';
            if ($consulted !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $consulted)) {
                throw new InvalidArgumentException('A data de consulta deve usar o formato AAAA-MM-DD.');
            }
            $sources[] = ['title' => $source['title'], 'url' => $url, 'consulted_at' => $consulted, 'scope' => $source['scope'] ?? ''];
        }

        $checks = [];
        foreach ((array) ($evidence['checks'] ?? []) as $check) {
            $check = array_map(static fn ($value): string => trim((string) $value), (array) $check);
            if (!in_array($check['kind'] ?? '', self::CHECK_KINDS, true)) {
                throw new InvalidArgumentException('Tipo de verificação inválido. Use read, built, executed ou other.');
            }
            if (!in_array($check['result'] ?? '', self::CHECK_RESULTS, true)) {
                throw new InvalidArgumentException('Resultado de verificação inválido. Use passed, partial ou failed.');
            }
            if (($check['description'] ?? '') === '') {
                throw new InvalidArgumentException('Toda verificação precisa de uma descrição.');
            }
            $checks[] = ['kind' => $check['kind'], 'description' => $check['description'], 'result' => $check['result']];
        }

        return ['sources' => $sources, 'checks' => $checks, 'pending' => trim((string) ($evidence['pending'] ?? '')), 'public' => (bool) ($evidence['public'] ?? false)];
    }

    /**
     * Parse the editor form, where each line is "title | url | AAAA-MM-DD | scope" or "kind | description | result".
     * Interpreta o formulário do editor, em que cada linha é "título | url | AAAA-MM-DD | escopo" ou "tipo | descrição | resultado".
     *
     * @param array<string,mixed> $form
     * @return array<string,mixed>
     */
    public static function fromForm(array $form): array
    {
        $lines = static fn (string $field): array => array_values(array_filter(
            array_map('trim', preg_split('/\R/', (string) ($form[$field] ?? '')) ?: []),
            static fn (string $line): bool => $line !== ''
        ));
        $cells = static fn (string $line, int $count): array => array_pad(array_map('trim', explode('|', $line, $count)), $count, '');

        return [
            'sources' => array_map(static function (string $line) use ($cells): array {
                [$title, $url, $consulted, $scope] = $cells($line, 4);
                return ['title' => $title, 'url' => $url, 'consulted_at' => $consulted, 'scope' => $scope];
            }, $lines('sources')),
            'checks' => array_map(static function (string $line) use ($cells): array {
                [$kind, $description, $result] = $cells($line, 3);
                return ['kind' => $kind, 'description' => $description, 'result' => $result];
            }, $lines('checks')),
            'pending' => (string) ($form['pending'] ?? ''),
            'public' => ($form['public'] ?? '') === '1',
        ];
    }

    /** @param array<string,mixed>|null $evidence */
    public static function isComplete(?array $evidence): bool
    {
        // Complete means at least one traceable source and one declared check; pending notes may remain.
        // Completo significa ao menos uma fonte rastreável e uma verificação declarada; pendências podem continuar.
        return $evidence !== null && $evidence['sources'] !== [] && $evidence['checks'] !== [];
    }

    public function isRequired(string $contentType): bool
    {
        $query = $this->db->prepare('SELECT 1 FROM content_type_evidence_requirements WHERE content_type = ?');
        $query->execute([$contentType]);

        return (bool) $query->fetchColumn();
    }

    public function setRequired(string $contentType, bool $required): void
    {
        // Switching the rule off forgets its start time, so switching it on again starts a new period.
        // Desligar a regra esquece seu início, então religá-la começa um novo período.
        if (!$required) {
            $this->db->prepare('DELETE FROM content_type_evidence_requirements WHERE content_type = ?')->execute([$contentType]);
            $this->db->prepare('DELETE FROM content_type_evidence_requirement_since WHERE content_type = ?')->execute([$contentType]);

            return;
        }
        $this->db->prepare('INSERT OR IGNORE INTO content_type_evidence_requirements (content_type) VALUES (?)')->execute([$contentType]);
        $this->db->prepare('INSERT OR IGNORE INTO content_type_evidence_requirement_since (content_type, required_since) VALUES (?, ?)')
            ->execute([$contentType, gmdate('c')]);
    }

    /** @return list<string> */
    public function requiredTypes(): array
    {
        return array_map('strval', $this->db->query('SELECT content_type FROM content_type_evidence_requirements ORDER BY content_type')->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Tell whether a page may be presented as "published". The requirement applies only to pages created after
     * the content type started requiring evidence; older pages keep their status even without a record.
     * Informa se a página pode ser apresentada como "publicada". A exigência vale só para páginas criadas depois
     * que o tipo de conteúdo passou a exigir evidência; páginas anteriores mantêm a situação mesmo sem registro.
     */
    public function allowsPublished(string $pageId): bool
    {
        return !$this->requiresFor($pageId) || self::isComplete($this->of($pageId));
    }

    /**
     * Whether this particular page falls under its content type's evidence requirement.
     * Se esta página específica está sujeita à exigência de evidência do seu tipo de conteúdo.
     */
    public function requiresFor(string $pageId): bool
    {
        // julianday() compares the instants, so different ISO 8601 offsets cannot change the outcome.
        // julianday() compara os instantes, então offsets ISO 8601 diferentes não alteram o resultado.
        $query = $this->db->prepare(
            "SELECT 1 FROM pages p
             JOIN content_type_evidence_requirements r ON r.content_type = COALESCE((SELECT m.content_type FROM page_metadata m WHERE m.page_id = p.id), 'reference')
             JOIN content_type_evidence_requirement_since s ON s.content_type = r.content_type
             WHERE p.id = ? AND julianday(p.created_at) >= julianday(s.required_since)"
        );
        $query->execute([$pageId]);

        return (bool) $query->fetchColumn();
    }

    /**
     * Status shown to readers and editors: the stored status, downgraded from "published" to "review" when required
     * evidence is missing. Stored data is never rewritten, so completing the record restores "published" at once.
     * Situação exibida a leitores e editores: a situação gravada, rebaixada de "published" para "review" quando falta
     * a evidência exigida. O dado gravado nunca é reescrito; completar o registro restaura "published" imediatamente.
     */
    public function effectiveStatus(string $pageId, string $storedStatus): string
    {
        return $storedStatus === PagePublicStatus::PUBLISHED && !$this->allowsPublished($pageId) ? PagePublicStatus::REVIEW : $storedStatus;
    }

    /** @param array<string,mixed>|null $evidence */
    public static function toForm(?array $evidence): array
    {
        $evidence ??= ['sources' => [], 'checks' => [], 'pending' => '', 'public' => false];

        return [
            'sources' => implode("\n", array_map(static fn (array $s): string => rtrim(implode(' | ', [$s['title'], $s['url'], $s['consulted_at'], $s['scope']]), ' |'), $evidence['sources'])),
            'checks' => implode("\n", array_map(static fn (array $c): string => implode(' | ', [$c['kind'], $c['description'], $c['result']]), $evidence['checks'])),
            'pending' => $evidence['pending'],
            'public' => $evidence['public'],
        ];
    }
}
