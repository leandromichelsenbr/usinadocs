<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Presentation;

/**
 * EN: Renders the small Markdown subset that editorial text and notice blocks may opt into with
 * `"format": "markdown"`. The output is built only from escaped text plus a fixed list of tags, so
 * stored content can never inject its own HTML, attributes or scripts.
 *
 * PT: Renderiza o pequeno subconjunto de Markdown que blocos de texto e de aviso podem adotar com
 * `"format": "markdown"`. A saída é montada apenas com texto escapado e uma lista fixa de tags, então
 * o conteúdo armazenado nunca consegue injetar HTML, atributos ou scripts próprios.
 */
final class EditorialMarkdown
{
    /**
     * EN: Supported syntax, chosen to cover technical articles without a third-party parser (the server
     * has no Composer, see deploy/usina-news): blank lines separate paragraphs; lines starting with "- "
     * or "* " form a bulleted list; lines starting with "1. " form a numbered list; inline `code`,
     * **bold**, *italic* and [text](https://link). Anything else stays as literal, escaped text.
     *
     * PT: Sintaxe aceita, escolhida para cobrir artigos técnicos sem um parser de terceiros (o servidor não
     * tem Composer, veja deploy/usina-news): linhas em branco separam parágrafos; linhas iniciadas por "- "
     * ou "* " formam lista com marcadores; linhas iniciadas por "1. " formam lista numerada; `código`,
     * **negrito**, *itálico* e [texto](https://link) dentro da linha. O resto permanece como texto literal escapado.
     */
    public static function render(?string $source): string
    {
        $source = str_replace(["\r\n", "\r"], "\n", (string) $source);
        $html = [];
        // EN: Work one paragraph-sized chunk at a time; a chunk becomes a list only when every line is an item.
        // PT: Trabalha um trecho do tamanho de um parágrafo por vez; ele vira lista só se todas as linhas forem itens.
        foreach (preg_split('/\n\s*\n/', trim($source)) ?: [] as $chunk) {
            $lines = array_values(array_filter(array_map('rtrim', explode("\n", $chunk)), static fn (string $line): bool => trim($line) !== ''));
            if ($lines === []) continue;
            $html[] = self::chunk($lines);
        }

        return implode("\n", $html);
    }

    /** @param list<string> $lines */
    private static function chunk(array $lines): string
    {
        foreach (['ul' => '/^\s*[-*]\s+(.*)$/', 'ol' => '/^\s*\d+[.)]\s+(.*)$/'] as $tag => $pattern) {
            $items = [];
            foreach ($lines as $line) {
                if (!preg_match($pattern, $line, $match)) {
                    $items = null;
                    break;
                }
                $items[] = '<li>'.self::inline($match[1]).'</li>';
            }
            if ($items !== null) return '<'.$tag.'>'.implode('', $items).'</'.$tag.'>';
        }

        // EN: A single newline inside a paragraph is kept as a visible line break, as authors expect in a textarea.
        // PT: Uma quebra simples dentro do parágrafo vira quebra visível, como o autor espera ao digitar no campo de texto.
        return '<p>'.implode('<br>', array_map(self::inline(...), $lines)).'</p>';
    }

    private static function inline(string $text): string
    {
        // EN: Code spans are cut out first so their contents are never read as emphasis or links.
        // PT: Trechos de código são separados primeiro para que seu conteúdo nunca seja lido como ênfase ou link.
        $parts = preg_split('/(`[^`]+`)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $out = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $out .= '<code>'.self::escape(substr($part, 1, -1)).'</code>';
                continue;
            }
            // EN: Escape before adding tags: every replacement below works on already-safe text.
            // PT: Escapa antes de inserir tags: todas as substituições abaixo trabalham sobre texto já seguro.
            $safe = self::escape($part);
            // EN: Only absolute HTTPS links are accepted, matching the rule used for inline source links.
            // PT: Só links HTTPS absolutos são aceitos, a mesma regra usada nos links de fonte dentro do texto.
            $safe = preg_replace('/\[([^\]]+)\]\((https:\/\/[^\s)"<>]+)\)/', '<a href="$2" rel="noopener noreferrer">$1</a>', $safe) ?? $safe;
            $safe = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/', '<strong>$1</strong>', $safe) ?? $safe;
            $safe = preg_replace('/(?<![\w*])\*(?=\S)([^*]+?)(?<=\S)\*(?![\w*])/', '<em>$1</em>', $safe) ?? $safe;
            $out .= $safe;
        }

        return $out;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
