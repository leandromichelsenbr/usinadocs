<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Content;

/**
 * Structured blocks for technical documentation: syntax and return, parameters, collapsible methods,
 * labelled lists (notes, practices, pitfalls) and related pages. They come from the fields that the
 * AdvPL Guide keeps for functions, commands, classes and entry points, so those pages can be rebuilt
 * without losing visible information.
 *
 * Blocos estruturados para documentação técnica: sintaxe e retorno, parâmetros, métodos recolhíveis,
 * listas nomeadas (observações, boas práticas, armadilhas) e páginas relacionadas. Eles vêm dos campos
 * que o AdvPL Guia mantém para funções, comandos, classes e pontos de entrada, para que essas páginas
 * possam ser recriadas sem perder informação visível.
 */
final class TechnicalBlocks
{
    public const TYPES = ['signature', 'parameters', 'method', 'list', 'related'];
    public const LIST_STYLES = ['notes', 'practices', 'pitfalls', 'plain'];

    /**
     * Returns display-ready data. Stored revisions are never rewritten, so imported or older blocks
     * with missing or loose fields still render safely.
     *
     * Devolve dados prontos para exibição. Revisões gravadas nunca são reescritas, então blocos importados
     * ou antigos com campos ausentes ou soltos continuam sendo exibidos com segurança.
     */
    public static function normalize(string $type, array $data): array
    {
        return match ($type) {
            'signature' => ['signature' => self::text($data['signature'] ?? ''), 'returns' => self::text($data['returns'] ?? ''), 'language' => self::text($data['language'] ?? '')],
            'parameters' => ['title' => self::text($data['title'] ?? ''), 'items' => self::parameters($data['items'] ?? [])],
            'method' => [
                'name' => self::text($data['name'] ?? ''), 'signature' => self::text($data['signature'] ?? ''),
                'description' => self::text($data['description'] ?? ''), 'returns' => self::text($data['returns'] ?? ''),
                'language' => self::text($data['language'] ?? ''), 'parameters' => self::parameters($data['parameters'] ?? []),
            ],
            'list' => [
                'title' => self::text($data['title'] ?? ''),
                'style' => in_array($data['style'] ?? null, self::LIST_STYLES, true) ? $data['style'] : 'plain',
                'items' => self::lines($data['items'] ?? []),
            ],
            'related' => ['title' => self::text($data['title'] ?? ''), 'items' => self::related($data['items'] ?? [])],
            default => $data,
        };
    }

    /**
     * True when a block has none of its essential fields, so readers never see an empty frame and a
     * required artifact left blank does not count as present for publication.
     *
     * Verdadeiro quando o bloco não tem nenhum dos campos essenciais, para que o leitor nunca veja um
     * quadro vazio e um artefato obrigatório deixado em branco não conte como presente na publicação.
     */
    public static function isEmpty(string $type, array $data): bool
    {
        $blank = static fn (mixed $value): bool => !is_string($value) || trim($value) === '';
        if (in_array($type, self::TYPES, true)) {
            $data = self::normalize($type, $data);
        }

        return match ($type) {
            'signature' => $data['signature'] === '',
            'parameters', 'list', 'related' => $data['items'] === [],
            'method' => $data['name'] === '',
            'text' => $blank($data['body'] ?? null) && $blank($data['title'] ?? null),
            'heading' => $blank($data['text'] ?? null),
            'notice' => $blank($data['body'] ?? null),
            'code' => $blank($data['code'] ?? null),
            'image' => $blank($data['id'] ?? null),
            default => false,
        };
    }

    /**
     * Builds a stable, language-neutral anchor for a method, so links and the future search (P8) can
     * open the right collapsed entry. Repeated names get a numeric suffix.
     *
     * Monta uma âncora estável e neutra de idioma para um método, para que links e a futura pesquisa (P8)
     * abram a entrada recolhida certa. Nomes repetidos recebem um sufixo numérico.
     */
    public static function anchor(string $name, array &$used): string
    {
        $ascii = (string) (function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        $base = 'method-'.($slug !== '' ? $slug : 'item');
        $anchor = $base;
        for ($n = 2; isset($used[$anchor]); $n++) {
            $anchor = $base.'-'.$n;
        }
        $used[$anchor] = true;

        return $anchor;
    }

    /**
     * Reads parameters from the editor's lines ("name | type | required | description") or from arrays.
     * "Required" accepts yes/no words in the three languages, so the reader always sees it as text.
     *
     * Lê parâmetros das linhas do editor ("nome | tipo | obrigatório | descrição") ou de arrays.
     * "Obrigatório" aceita sim/não nos três idiomas, e o leitor sempre o vê como texto.
     */
    public static function parameters(mixed $items): array
    {
        if (is_string($items)) {
            $items = array_map(static function (string $line): array {
                $parts = array_map('trim', explode('|', $line, 4));

                return ['name' => $parts[0] ?? '', 'type' => $parts[1] ?? '', 'required' => $parts[2] ?? '', 'description' => $parts[3] ?? ''];
            }, preg_split('/\R/', $items) ?: []);
        }
        $result = [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (!is_array($item) || self::text($item['name'] ?? '') === '') {
                continue;
            }
            $required = $item['required'] ?? false;
            if (is_string($required)) {
                $required = in_array(mb_strtolower(trim($required)), ['1', 'true', 'sim', 's', 'yes', 'y', 'sí', 'si', 'obrigatório', 'obrigatorio', 'required', 'obligatorio'], true);
            }
            $result[] = ['name' => self::text($item['name']), 'type' => self::text($item['type'] ?? ''), 'required' => (bool) $required, 'description' => self::text($item['description'] ?? '')];
        }

        return $result;
    }

    /**
     * Related pages accept only local paths with a single slash and web URLs, like the bibliography.
     * Os relacionados aceitam só caminhos locais com uma barra e URLs web, como a bibliografia.
     */
    private static function related(mixed $items): array
    {
        if (is_string($items)) {
            $items = array_map(static function (string $line): array {
                $parts = array_map('trim', explode('|', $line, 3));

                return ['title' => $parts[0] ?? '', 'url' => $parts[1] ?? '', 'kind' => $parts[2] ?? ''];
            }, preg_split('/\R/', $items) ?: []);
        }
        $result = [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = self::text($item['title'] ?? '');
            $url = self::text($item['url'] ?? '');
            $local = str_starts_with($url, '/') && !str_starts_with($url, '//');
            $web = preg_match('#^https?://[^\s/]+#i', $url) === 1;
            if ($title === '' || !($local || $web)) {
                continue;
            }
            $result[] = ['title' => $title, 'url' => $url, 'kind' => self::text($item['kind'] ?? '')];
        }

        return $result;
    }

    private static function lines(mixed $items): array
    {
        if (is_string($items)) {
            $items = preg_split('/\R/', $items) ?: [];
        }

        return array_values(array_filter(array_map(static fn (mixed $item): string => self::text($item), is_array($items) ? $items : []), static fn (string $item): bool => $item !== ''));
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : (is_int($value) || is_float($value) ? (string) $value : '');
    }
}
