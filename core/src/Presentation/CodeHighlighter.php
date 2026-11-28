<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Presentation;

/**
 * Server-side, dependency-free syntax highlighting for code examples.
 *
 * The tokenizer recognizes comments, strings, numbers and keywords for a small set of languages and wraps
 * them in <span> elements. Each kind also changes the font style or weight in CSS, so meaning never depends
 * on color alone. Every token is HTML-escaped before it is wrapped, and the plain code text stays intact
 * inside <code>, which is what the copy button reads. Unknown languages are escaped without highlighting.
 *
 * Destaque de sintaxe no servidor, sem dependências, para exemplos de código.
 *
 * O tokenizador reconhece comentários, strings, números e palavras reservadas de um pequeno conjunto de
 * linguagens e os envolve em elementos <span>. Cada tipo também muda o estilo ou o peso da fonte no CSS, para
 * que o significado nunca dependa só da cor. Todo token é escapado antes de ser envolvido, e o texto puro do
 * código continua intacto dentro de <code>, que é o que o botão copiar lê. Linguagens desconhecidas são apenas escapadas.
 */
final class CodeHighlighter
{
    private const KEYWORDS = [
        // AdvPL/TLPP is case-insensitive, so keywords are matched without case below.
        // AdvPL/TLPP não diferencia caixa, por isso as palavras reservadas são comparadas sem caixa abaixo.
        'advpl' => ['function', 'user', 'static', 'local', 'private', 'public', 'default', 'return', 'if', 'else', 'elseif', 'endif',
            'while', 'enddo', 'for', 'to', 'step', 'next', 'do', 'case', 'otherwise', 'endcase', 'begin', 'sequence', 'end', 'recover',
            'class', 'endclass', 'method', 'data', 'from', 'self', 'nil', 'exit', 'loop', 'include', 'define', 'ifdef', 'endif', 'namespace', 'using'],
        'php' => ['function', 'return', 'if', 'else', 'elseif', 'foreach', 'for', 'while', 'as', 'new', 'class', 'final', 'public',
            'private', 'protected', 'static', 'const', 'use', 'namespace', 'try', 'catch', 'throw', 'null', 'true', 'false', 'array', 'match', 'fn', 'declare'],
        'javascript' => ['function', 'return', 'if', 'else', 'for', 'while', 'const', 'let', 'var', 'new', 'class', 'import', 'export',
            'from', 'async', 'await', 'try', 'catch', 'throw', 'null', 'undefined', 'true', 'false', 'this'],
        'sql' => ['select', 'from', 'where', 'and', 'or', 'not', 'insert', 'into', 'values', 'update', 'set', 'delete', 'join', 'left',
            'inner', 'on', 'group', 'by', 'order', 'having', 'as', 'null', 'is', 'in', 'create', 'table', 'distinct', 'limit', 'union'],
    ];

    private const ALIASES = ['tlpp' => 'advpl', 'prw' => 'advpl', 'js' => 'javascript', 'ts' => 'javascript', 'typescript' => 'javascript'];

    public static function language(?string $language): string
    {
        $language = strtolower(trim((string) $language));

        return self::ALIASES[$language] ?? $language;
    }

    public static function highlight(string $code, ?string $language): string
    {
        $language = self::language($language);
        $keywords = self::KEYWORDS[$language] ?? null;
        if ($keywords === null) {
            return htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        // One alternation, tried left to right: comments first so quotes inside comments are not strings.
        // Uma única alternância, testada da esquerda para a direita: comentários primeiro, para aspas dentro deles não virarem strings.
        $comment = match ($language) {
            'sql' => '--[^\n]*|\/\*[\s\S]*?\*\/',
            'php' => '\/\/[^\n]*|#[^\n]*|\/\*[\s\S]*?\*\/',
            default => '\/\/[^\n]*|\/\*[\s\S]*?\*\/',
        };
        $pattern = '/(?<comment>'.$comment.')|(?<string>"(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\\n]|\\\\.)*\')|(?<number>\b\d+(?:\.\d+)?\b)|(?<word>#?[A-Za-z_][A-Za-z0-9_]*)/u';
        $lookup = array_flip($keywords);
        $html = '';
        $offset = 0;
        if (preg_match_all($pattern, $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        foreach ($matches as $match) {
            [$text, $position] = $match[0];
            $html .= htmlspecialchars(substr($code, $offset, $position - $offset), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $offset = $position + strlen($text);
            $kind = match (true) {
                ($match['comment'][0] ?? '') !== '' => 'comment',
                ($match['string'][0] ?? '') !== '' => 'string',
                ($match['number'][0] ?? '') !== '' => 'number',
                isset($lookup[strtolower(ltrim($text, '#'))]) => 'keyword',
                default => null,
            };
            $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= $kind === null ? $escaped : '<span class="tok-'.$kind.'">'.$escaped.'</span>';
        }

        return $html.htmlspecialchars(substr($code, $offset), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
