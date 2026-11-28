<?php

declare(strict_types=1);

namespace UsinaDocs\Tools\AdvplGuide;

/**
 * Maps one AdvPL Guide entry to a Usina Docs page: content type, public status, dates and one revision per
 * language, built from the technical blocks of P5. Every source field is either mapped, or listed in the
 * report with the reason it was left out, so nothing disappears silently.
 *
 * Converte uma entrada do AdvPL Guia em uma página do Usina Docs: tipo de conteúdo, situação pública, datas e
 * uma revisão por idioma, montada com os blocos técnicos da P5. Todo campo de origem é convertido ou aparece
 * no relatório com o motivo da exclusão, para que nada desapareça em silêncio.
 */
final class PageMapper
{
    public const LANGUAGES = ['pt' => 'pt-BR', 'en' => 'en', 'es' => 'es'];

    /** Model names first, then the visible "kind" used by older entries that have no model. / Primeiro o modelo, depois o "kind" visível usado pelas entradas antigas sem modelo. */
    private const TYPES = [
        'function' => 'function', 'command' => 'function', 'class' => 'class', 'entry-point' => 'entry_point',
        'foundation' => 'reference', 'guide' => 'reference', 'solution-guide' => 'reference', 'article' => 'article',
        'Função' => 'function', 'Comando' => 'function', 'Classe' => 'class', 'Ponto de entrada' => 'entry_point',
        'Ponto de entrada MVC' => 'entry_point', 'Fundamento' => 'reference', 'Fonte histórica' => 'reference',
        'Rotina automática' => 'reference', 'Governança técnica' => 'reference', 'Pontos de entrada' => 'reference',
        'Guia prático' => 'reference', 'Guia de solução prática' => 'reference', 'Análise técnica' => 'article',
    ];

    /** Models that have no counterpart yet (collections arrive with P10). / Modelos ainda sem equivalente (coleções chegam com a P10). */
    private const SKIPPED = ['collection' => 'collections (indexes) are planned for P10', 'Índice' => 'collections (indexes) are planned for P10'];

    /** Fields consumed by the mapping. / Campos aproveitados pela conversão. */
    private const MAPPED = ['model', 'slug', 'title', 'summary', 'description', 'signature', 'returns', 'parameters', 'methods', 'examples',
        'example', 'notes', 'practices', 'pitfalls', 'related', 'references', 'source', 'translations', 'status', 'created_iso', 'reviewed_iso', 'kind'];

    /** Fields left out on purpose, with the reason shown in the report. / Campos deixados de fora de propósito, com o motivo exibido no relatório. */
    private const DISCARDED = [
        'tags' => 'hashtags exist only for articles; technical pages are found by title and future search (P8)',
        'seo_title' => 'the core derives the search title from the page title (P6)',
        'seo_description' => 'the core derives the search description from the summary (P6)',
        'reviewer' => 'authors are separate records in the core; review is kept as the editorial review date',
        'original_language' => 'the Portuguese edition is the original in the core',
        'created_at' => 'display text; the ISO date created_iso is used',
        'reviewed_at' => 'display text; the ISO date reviewed_iso is used',
        '_require_editorial_dates' => 'internal flag of the guide',
        'pe_doc_status' => 'internal editorial tracking of the guide',
        'solution' => 'solution-guide structure is planned for P19',
        'template' => 'page template choice of the guide',
        'article' => 'article layout data of the guide; the text fields are imported',
    ];

    /** Required artifacts of the seeded core models (P5), checked so editors know which pages need work before the next edit can be published. / Artefatos obrigatórios dos modelos do núcleo (P5), conferidos para os editores saberem quais páginas precisam de ajuste antes da próxima edição ser publicada. */
    private const REQUIRED = [
        'function' => ['signature', 'text', 'reference'], 'class' => ['signature', 'text', 'method', 'reference'],
        'entry_point' => ['signature', 'text', 'reference'], 'reference' => ['text', 'reference'], 'article' => ['text', 'reference'],
    ];

    private const COPY = [
        'pt' => ['default' => 'Padrão', 'example' => 'Exemplo', 'returns' => 'Retorno'],
        'en' => ['default' => 'Default', 'example' => 'Example', 'returns' => 'Returns'],
        'es' => ['default' => 'Predeterminado', 'example' => 'Ejemplo', 'returns' => 'Retorno'],
    ];

    /**
     * @param array<string, list<string>> $importedSlugs slugs that will exist in the core and their editions, so related links stay internal
     */
    public function __construct(private readonly array $importedSlugs, private readonly string $legacyOrigin = 'https://advpl.usinabr.com.br')
    {
    }

    /** Editions an entry will have: Portuguese plus each translation. / Edições que a entrada terá: português e cada tradução. */
    public static function languages(array $entry): array
    {
        return array_merge(['pt'], array_keys(array_filter(['en' => $entry['translations']['en'] ?? null, 'es' => $entry['translations']['es'] ?? null], 'is_array')));
    }

    public static function contentType(array $entry): ?string
    {
        return self::TYPES[$entry['model'] ?? ''] ?? self::TYPES[$entry['kind'] ?? ''] ?? null;
    }

    public static function skipReason(array $entry): ?string
    {
        if (isset(self::SKIPPED[$entry['model'] ?? ''])) {
            return self::SKIPPED[$entry['model']];
        }
        if (!isset($entry['model']) && isset(self::SKIPPED[$entry['kind'] ?? ''])) {
            return self::SKIPPED[$entry['kind']];
        }

        return self::contentType($entry) === null ? 'unknown model "'.($entry['model'] ?? $entry['kind'] ?? '').'"' : null;
    }

    /** The core accepts lowercase letters, digits and hyphens in addresses. / O núcleo aceita letras minúsculas, dígitos e hífens nos endereços. */
    public static function slug(string $slug): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($slug)), '-');
    }

    /** Old public address, following the guide's rewrite rules. / Endereço público antigo, conforme as regras de reescrita do guia. */
    public function legacyUrl(string $language, string $slug): string
    {
        $standalone = ['fwmbrowse', 'msgalert', 'linguagem-advpl', 'operadores-advpl', 'escopo-variaveis'];

        return $this->legacyOrigin.'/'.$language.(in_array($slug, $standalone, true) ? '/' : '/topic/').$slug.'/';
    }

    /**
     * @return array{page: array, revisions: array<string, array>, report: array}
     */
    public function map(array $entry): array
    {
        $source = (string) $entry['slug'];
        $slug = self::slug($source);
        $id = 'advpl-'.$slug;
        $type = (string) self::contentType($entry);
        $report = ['slug' => $source, 'page_id' => $id, 'content_type' => $type, 'discarded' => [], 'warnings' => []];
        if ($slug !== $source) {
            $report['warnings'][] = 'address normalized from "'.$source.'" to "'.$slug.'"';
        }
        foreach (array_keys($entry) as $field) {
            if (isset(self::DISCARDED[$field])) {
                $report['discarded'][$field] = self::DISCARDED[$field];
            } elseif (!in_array($field, self::MAPPED, true)) {
                $report['discarded'][$field] = 'unknown field, not imported';
            }
        }

        $created = self::iso($entry['created_iso'] ?? null);
        $reviewed = self::iso($entry['reviewed_iso'] ?? null);
        $languages = [];
        foreach (self::languages($entry) as $language) {
            $languages[$language] = $language === 'pt' ? $entry : $entry['translations'][$language];
        }

        $revisions = [];
        $localizations = [];
        // Revision numbers are unique per page across languages, as in the core: pt is 1, then en and es.
        // Os números de revisão são únicos por página entre idiomas, como no núcleo: pt é 1, depois en e es.
        $number = 0;
        foreach ($languages as $language => $fields) {
            $number++;
            $blocks = $this->blocks($entry, $fields, $language, $report);
            $title = self::text(self::pick($fields['title'] ?? null, $language)) ?: self::text(self::pick($entry['title'] ?? null, $language));
            $revision = [
                'page_id' => $id, 'language' => self::LANGUAGES[$language], 'number' => $number, 'status' => 'published',
                'title' => $title, 'summary' => self::text(self::pick($fields['summary'] ?? null, $language)),
                'created_at' => $created ?? gmdate('c'), 'published_at' => $reviewed ?? $created ?? gmdate('c'),
                'blocks' => $blocks, 'references' => [],
            ];
            // The revision id comes from its content: an unchanged re-run is skipped, a changed one becomes a new revision.
            // O id da revisão vem do conteúdo: uma nova execução sem mudança é ignorada; com mudança, vira nova revisão.
            $revision = ['id' => $id.'-'.$language.'-'.substr(hash('sha256', json_encode($revision, JSON_THROW_ON_ERROR)), 0, 12)] + $revision;
            $revisions[$language] = $revision;
            $missing = array_values(array_diff(self::REQUIRED[$type] ?? [], array_column($blocks, 'type')));
            if ($missing !== []) {
                $report['missing_required'][$language] = $missing;
            }
            $localizations[] = ['language' => self::LANGUAGES[$language], 'slug' => $slug, 'published_revision_id' => $revision['id']];
            $report['urls'][$language] = ['old' => $this->legacyUrl($language, $source), 'new' => '/'.$language.'/p/'.$slug];
        }

        $status = (string) ($entry['status'] ?? 'published');
        if (!in_array($status, ['published', 'review', 'soon'], true)) {
            $report['warnings'][] = 'unknown status "'.$status.'" imported as review';
            $status = 'review';
        }
        $page = [
            'id' => $id, 'site_id' => 'site-advpl-guide', 'created_at' => $created ?? gmdate('c'), 'updated_at' => $reviewed ?? $created ?? gmdate('c'),
            'localizations' => $localizations, 'content_type' => $type, 'cover_media_id' => null, 'public_status' => $status,
            'editorial_reviewed_at' => $reviewed,
        ];

        return ['page' => $page, 'revisions' => $revisions, 'report' => $report];
    }

    private function blocks(array $entry, array $fields, string $language, array &$report): array
    {
        $blocks = [];
        $add = static function (string $type, array $data) use (&$blocks): void {
            $blocks[] = ['type' => $type, 'data' => $data];
        };
        // Signatures are code, so an edition without its own falls back to the original one.
        // Assinaturas são código, então uma edição sem a sua usa a original.
        $signature = self::text(self::pick($fields['signature'] ?? null, $language)) ?: self::text(self::pick($entry['signature'] ?? null, $language));
        $returns = self::text(self::pick($fields['returns'] ?? null, $language));
        if ($signature !== '') {
            $add('signature', ['language' => 'advpl', 'signature' => $signature, 'returns' => $returns]);
        } elseif ($returns !== '') {
            // A signature block needs its syntax, so a lone return value is kept as a titled text.
            // Um bloco de assinatura precisa da sintaxe, então um retorno isolado vira um texto com título.
            $add('text', ['title' => self::COPY[$language]['returns'], 'body' => $returns]);
        }
        $description = self::text(self::pick($fields['description'] ?? null, $language));
        if ($description !== '') {
            $add('text', ['body' => $description]);
        }
        $parameters = $this->parameters($fields['parameters'] ?? [], $language);
        if ($parameters !== []) {
            $add('parameters', ['items' => $parameters]);
        }
        foreach (is_array($fields['methods'] ?? null) ? $fields['methods'] : [] as $method) {
            if (!is_array($method)) {
                continue;
            }
            $add('method', [
                'name' => self::text(self::pick($method['name'] ?? null, $language)), 'language' => 'advpl',
                'signature' => self::text(self::pick($method['signature'] ?? null, $language)),
                'description' => self::text(self::pick($method['description'] ?? null, $language)),
                'returns' => self::text(self::pick($method['returns'] ?? null, $language)),
                'parameters' => $this->parameters($method['parameters'] ?? [], $language),
            ]);
            if (isset($method['example'])) {
                // A method example becomes a code block after the methods, so the collapsed entry stays short.
                // O exemplo de um método vira um bloco de código depois dos métodos, para a entrada recolhida continuar curta.
                $add('code', ['language' => 'advpl', 'caption' => self::COPY[$language]['example'].': '.self::text(self::pick($method['name'] ?? null, $language)), 'code' => self::text(self::pick($method['example'], $language))]);
            }
        }
        $examples = is_array($fields['examples'] ?? null) ? $fields['examples'] : [];
        if (isset($fields['example']) && !is_array($fields['example'])) {
            $examples[] = ['code' => $fields['example']];
        }
        foreach ($examples as $example) {
            if (!is_array($example)) {
                continue;
            }
            $add('code', array_filter([
                'language' => 'advpl', 'caption' => self::text(self::pick($example['title'] ?? null, $language)),
                'code' => self::code(self::pick($example['code'] ?? null, $language)),
                'result' => self::text(self::pick($example['result'] ?? null, $language)),
            ], static fn (string $value): bool => $value !== ''));
            if (isset($example['image'])) {
                // Images need the media library of the destination, so they are listed for a manual upload.
                // Imagens precisam da biblioteca de mídia do destino, então são listadas para envio manual.
                $report['media'][] = is_array($example['image']) ? (string) ($example['image']['src'] ?? '') : (string) $example['image'];
                $report['discarded']['examples.image'] = 'example image not migrated automatically; listed in the media inventory';
            }
            if (isset($example['preview'])) {
                $report['discarded']['examples.preview'] = 'interactive emulator preview stays with the AdvPL Guide extension (outside the core)';
            }
        }
        $notes = self::lines(self::pick($fields['notes'] ?? null, $language));
        $practices = self::lines(self::pick($fields['practices'] ?? null, $language));
        if ($notes !== []) {
            $add('list', ['style' => 'notes', 'items' => $notes]);
        }
        // Many entries repeat the same text as notes and practices; the guide shows it once, so does the import.
        // Muitas entradas repetem o mesmo texto em observações e práticas; o guia mostra uma vez, e a importação também.
        if ($practices !== [] && $practices !== $notes) {
            $add('list', ['style' => 'practices', 'items' => $practices]);
        }
        $pitfalls = self::lines(self::pick($fields['pitfalls'] ?? null, $language));
        if ($pitfalls !== []) {
            $add('list', ['style' => 'pitfalls', 'items' => $pitfalls]);
        }
        $related = $this->related($fields['related'] ?? [], $language, $report);
        if ($related !== []) {
            $add('related', ['items' => $related]);
        }
        foreach (is_array($fields['references'] ?? null) ? $fields['references'] : [] as $reference) {
            $reference = is_array($reference) ? $reference : ['text' => $reference];
            $text = self::text(self::pick($reference['text'] ?? null, $language));
            if ($text !== '' || is_string($reference['url'] ?? null)) {
                $add('reference', array_filter(['title' => $text, 'url' => self::text($reference['url'] ?? '')], static fn (string $value): bool => $value !== ''));
            }
        }
        $source = self::text(self::pick($fields['source'] ?? $entry['source'] ?? null, $language));
        if ($source !== '') {
            $add('reference', ['title' => $source]);
        }

        foreach ($blocks as $position => &$block) {
            // Block ids are global in the core, so they include the page and edition.
            // Os ids de bloco são globais no núcleo, por isso incluem a página e a edição.
            $block = ['id' => 'block-'.substr(hash('sha256', $entry['slug']."\0".$language."\0".$position."\0".json_encode($block['data'], JSON_THROW_ON_ERROR)), 0, 20), 'type' => $block['type'], 'position' => $position + 1, 'data' => $block['data']];
        }
        unset($block);

        return $blocks;
    }

    private function parameters(mixed $parameters, string $language): array
    {
        $items = [];
        foreach (is_array($parameters) ? $parameters : [] as $parameter) {
            if (!is_array($parameter) || self::text(self::pick($parameter['name'] ?? null, $language)) === '') {
                continue;
            }
            // Extra columns of the guide (requirement, default, note) stay visible inside the description.
            // Colunas extras do guia (exigência, padrão, nota) continuam visíveis dentro da descrição.
            $extras = array_filter([
                self::text(self::pick($parameter['requirement'] ?? null, $language)),
                isset($parameter['default']) ? self::COPY[$language]['default'].': '.self::text(self::pick($parameter['default'], $language)) : '',
                self::text(self::pick($parameter['note'] ?? null, $language)),
            ], static fn (string $value): bool => $value !== '' && $value !== self::COPY[$language]['default'].': ');
            $description = self::text(self::pick($parameter['description'] ?? null, $language));
            $items[] = [
                'name' => self::text(self::pick($parameter['name'], $language)),
                'type' => self::text(self::pick($parameter['type'] ?? null, $language)),
                'required' => (bool) ($parameter['required'] ?? false),
                'description' => trim($description.($extras !== [] ? ' ('.implode(' · ', $extras).')' : '')),
            ];
        }

        return $items;
    }

    private function related(mixed $related, string $language, array &$report): array
    {
        $items = [];
        foreach (is_array($related) ? $related : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = self::text(self::pick($item['title'] ?? null, $language));
            $slug = self::text($item['slug'] ?? '');
            if ($title === '') {
                continue;
            }
            // Links stay inside the core when the target is imported; otherwise they keep pointing to the guide.
            // Os links ficam dentro do núcleo quando o destino é importado; senão continuam apontando para o guia.
            if (!isset($item['path']) && $slug !== '' && isset($this->importedSlugs[$slug])) {
                // A target without this edition is linked in its original language instead of a missing translation.
                // Um destino sem esta edição é vinculado no idioma original, em vez de uma tradução inexistente.
                $target = in_array($language, $this->importedSlugs[$slug], true) ? $language : 'pt';
                $url = '/'.$target.'/p/'.self::slug($slug);
            } else {
                $url = isset($item['path']) ? $this->legacyOrigin.'/'.$language.'/'.trim((string) $item['path'], '/').'/' : $this->legacyUrl($language, $slug);
                $report['external_links'][$url] = true;
            }
            if (isset($item['anchor'])) {
                $report['discarded']['related.anchor'] = 'anchors of the guide do not exist in the core; the link opens the page';
            }
            $items[] = array_filter(['title' => $title, 'url' => $url, 'kind' => self::text(self::pick($item['kind'] ?? null, $language))], static fn (string $value): bool => $value !== '');
        }

        return $items;
    }

    /** Localized values may be strings or maps keyed by language. / Valores localizados podem ser textos ou mapas por idioma. */
    private static function pick(mixed $value, string $language): mixed
    {
        if (is_array($value) && (isset($value['pt']) || isset($value['en']) || isset($value['es'])) && !array_is_list($value)) {
            return $value[$language] ?? $value['pt'] ?? reset($value);
        }

        return $value;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : (is_int($value) || is_float($value) ? (string) $value : '');
    }

    /** Older bundles store line breaks in code as the two characters "\n". / Bundles antigos guardam quebras de linha do código como os dois caracteres "\n". */
    private static function code(mixed $value): string
    {
        $code = is_string($value) ? $value : '';
        if (!str_contains($code, "\n") && str_contains($code, '\n')) {
            $code = str_replace('\n', "\n", $code);
        }

        return rtrim($code);
    }

    private static function lines(mixed $value): array
    {
        $items = is_array($value) ? $value : (is_string($value) ? [$value] : []);

        return array_values(array_filter(array_map(static fn (mixed $item): string => self::text($item), $items), static fn (string $item): bool => $item !== ''));
    }

    /** Dates become UTC ISO 8601, the form the core stores and validates. / As datas viram ISO 8601 em UTC, a forma que o núcleo grava e valida. */
    private static function iso(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
            return null;
        }

        return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:sP');
    }
}
