<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\ContentPackageService;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Core\Media\MediaLibrary;
use UsinaDocs\Core\Presentation\CodeHighlighter;

/**
 * Protects the code example contract: safe highlighting that does not rely on color, a copy control,
 * an expected result, a result image loaded only on demand, localized code per edition and package transfer.
 *
 * Protege o contrato dos exemplos de código: destaque seguro que não depende de cor, controle de cópia,
 * resultado esperado, imagem de resultado carregada só sob demanda, código localizado por edição e transferência por pacote.
 */
final class CodeExampleTest extends TestCase
{
    public function test_highlighter_escapes_markup_and_marks_token_kinds(): void
    {
        $html = CodeHighlighter::highlight("User Function Saudar()\n  Local cNome := \"<b>Ana</b>\" // diz \"oi\"\nReturn 10", 'tlpp');
        self::assertStringContainsString('<span class="tok-keyword">User</span> <span class="tok-keyword">Function</span>', $html);
        self::assertStringContainsString('<span class="tok-string">&quot;&lt;b&gt;Ana&lt;/b&gt;&quot;</span>', $html);
        // Quotes inside a comment stay part of the comment instead of opening a string.
        // Aspas dentro de um comentário continuam no comentário em vez de abrir uma string.
        self::assertStringContainsString('<span class="tok-comment">// diz &quot;oi&quot;</span>', $html);
        self::assertStringContainsString('<span class="tok-number">10</span>', $html);
        self::assertStringNotContainsString('<b>', $html);
        // Removing the spans must give back exactly the original text, which is what readers copy.
        // Remover os spans deve devolver exatamente o texto original, que é o que o leitor copia.
        self::assertSame("User Function Saudar()\n  Local cNome := \"<b>Ana</b>\" // diz \"oi\"\nReturn 10", html_entity_decode(strip_tags($html), ENT_QUOTES));
        self::assertSame('&lt;script&gt;', CodeHighlighter::highlight('<script>', 'unknown'));
    }

    public function test_code_examples_render_localized_with_copy_result_and_on_demand_image(): void
    {
        $root = sys_get_temp_dir().'/usinadocs-code-'.bin2hex(random_bytes(8));
        mkdir($root, 0700);
        $project = dirname(__DIR__);
        symlink($project.'/templates', $root.'/templates');
        $_SESSION = [];
        try {
            $path = $root.'/site.sqlite';
            $db = Database::connect($path);
            Schema::migrate($db, $project);
            Schema::seed($db);
            $media = new MediaLibrary($db, $root.'/storage/media');
            file_put_contents($root.'/result.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+VmboAAAAASUVORK5CYII='));
            $image = $media->store($root.'/result.png', 'result.png', 'Resultado');

            $editorial = new EditorialService($db);
            $page = $editorial->create('Saudação', 'saudacao', '', '', '', '', 'reference');
            $editorial->replaceDraftBlocks($page, 'pt', [['type' => 'code', 'data' => [
                'language' => 'advpl', 'caption' => 'Exemplo', 'result' => 'Olá, Ana', 'result_image' => $image,
                'code' => "// Mostra a saudação\nLocal cNome := \"Ana\"",
            ]]]);
            $editorial->publish($page);
            // Each edition has its own block, so the English example uses English comments and variable names.
            // Cada edição tem seu próprio bloco, então o exemplo em inglês usa comentários e variáveis em inglês.
            $editorial->createTranslation($page, 'en', 'greeting');
            $editorial->replaceDraftBlocks($page, 'en', [['type' => 'code', 'data' => [
                'language' => 'advpl', 'result' => 'Hello, Ana', 'code' => "// Shows the greeting\nLocal cName := \"Ana\"",
            ]]]);
            $editorial->publishLocalized($page, 'en');

            $app = AppFactory::create($root, $path);
            $request = static fn (string $url) => (new ServerRequestFactory())->createServerRequest('GET', 'https://docs.example.test'.$url);
            $pt = (string) $app->handle($request('/pt/p/saudacao'))->getBody();
            self::assertStringContainsString('<span class="code-language">advpl</span>', $pt);
            self::assertStringContainsString('class="code-copy"', $pt);
            self::assertStringContainsString('role="status" aria-live="polite"', $pt);
            self::assertStringContainsString('<span class="tok-comment">// Mostra a saudação</span>', $pt);
            self::assertStringContainsString('<pre class="code-result">Olá, Ana</pre>', $pt);
            // The result image is only a button until the reader asks for it.
            // A imagem de resultado é apenas um botão até o leitor pedi-la.
            self::assertStringContainsString('class="image-trigger" data-image-src="/media/'.$image.'"', $pt);
            self::assertStringNotContainsString('<img src="/media/'.$image, $pt);

            $en = (string) $app->handle($request('/en/p/greeting'))->getBody();
            self::assertStringContainsString('<span class="tok-comment">// Shows the greeting</span>', $en);
            self::assertStringContainsString('cName', $en);

            // The result image is exported with the package, like images placed directly in the text.
            // A imagem de resultado é exportada no pacote, como as imagens colocadas diretamente no texto.
            $package = (new ContentPackageService($db, $media))->exportPublishedPage($page);
            self::assertNotNull($package);
            $zipPath = $root.'/package.zip';
            file_put_contents($zipPath, $package['content']);
            $zip = new \ZipArchive();
            $zip->open($zipPath);
            $catalog = json_decode((string) $zip->getFromName('media/media.json'), true, 512, JSON_THROW_ON_ERROR);
            $zip->close();
            self::assertContains($image, array_column($catalog['images'] ?? $catalog, 'id'));
        } finally {
            exec('rm -rf '.escapeshellarg($root));
        }
    }
}
