<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\ArticleSections;
use UsinaDocs\Core\Content\ContentPackageService;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Core\Presentation\EditorialMarkdown;

/**
 * EN: Covers two editorial gaps found while publishing a technical article by package: formatted text
 * (paragraphs, lists, emphasis) and keeping an article's homepage section across export and import.
 * PT: Cobre duas lacunas editoriais encontradas ao publicar um artigo técnico por pacote: texto formatado
 * (parágrafos, listas, ênfase) e a preservação da editoria do artigo na exportação e importação.
 */
final class EditorialMarkdownAndPackageSectionTest extends TestCase
{
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) @unlink($path);
    }

    private function database(): \PDO
    {
        $path = sys_get_temp_dir().'/usinadocs-md-'.bin2hex(random_bytes(5)).'.sqlite';
        $this->paths[] = $path;
        $db = Database::connect($path);
        Schema::migrate($db, dirname(__DIR__));
        Schema::seed($db);
        (new ArticleSections($db))->save(null, ['slug' => 'seguranca-teste', 'title_pt' => 'Segurança', 'title_en' => 'Security', 'title_es' => 'Seguridad', 'blocked' => '0']);

        return $db;
    }

    public function test_markdown_renders_paragraphs_lists_and_emphasis(): void
    {
        $html = EditorialMarkdown::render("Primeiro **forte** e *leve* com `X25519MLKEM768`.\n\n- um\n- dois\n\n1. passo\n2. outro\n\n[RFC](https://www.rfc-editor.org/rfc/rfc9954)");

        self::assertStringContainsString('<p>Primeiro <strong>forte</strong> e <em>leve</em> com <code>X25519MLKEM768</code>.</p>', $html);
        self::assertStringContainsString('<ul><li>um</li><li>dois</li></ul>', $html);
        self::assertStringContainsString('<ol><li>passo</li><li>outro</li></ol>', $html);
        self::assertStringContainsString('<a href="https://www.rfc-editor.org/rfc/rfc9954" rel="noopener noreferrer">RFC</a>', $html);
    }

    public function test_markdown_never_lets_stored_html_or_unsafe_links_through(): void
    {
        // EN: Regression guard: the filter is marked safe in Twig, so escaping is its own responsibility.
        // PT: Proteção contra regressão: o filtro é marcado como seguro no Twig, então escapar é responsabilidade dele.
        $html = EditorialMarkdown::render('<script>alert(1)</script> [x](javascript:alert(1)) `<b>` 2 * 3 * 4');

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('href="javascript', $html);
        self::assertStringContainsString('<code>&lt;b&gt;</code>', $html);
        self::assertStringNotContainsString('<em>', $html);
    }

    public function test_public_page_renders_only_opted_in_blocks_as_markdown(): void
    {
        // EN: Existing plain bodies must keep their literal asterisks; only "format": "markdown" changes rendering.
        // PT: Textos simples existentes mantêm os asteriscos literais; só "format": "markdown" muda a renderização.
        $db = $this->database();
        $service = new EditorialService($db);
        $page = $service->create('Markdown', 'markdown-publico', '', '', '');
        $service->replaceDraftBlocks($page, 'pt', [
            ['type' => 'text', 'data' => ['body' => "- **novo**
- item", 'format' => 'markdown']],
            ['type' => 'text', 'data' => ['body' => 'Texto **antigo** literal']],
            ['type' => 'notice', 'data' => ['body' => 'Aviso com `código`', 'format' => 'markdown']],
        ]);
        $service->publish($page);
        $body = AppFactory::create(dirname(__DIR__), end($this->paths))->handle((new ServerRequestFactory())->createServerRequest('GET', '/pt/p/markdown-publico'))->getBody()->__toString();

        self::assertStringContainsString('<ul><li><strong>novo</strong></li><li>item</li></ul>', $body);
        self::assertStringContainsString('Texto **antigo** literal', $body);
        self::assertStringContainsString('<aside class="notice"><p>Aviso com <code>código</code></p></aside>', $body);
    }

    public function test_article_section_travels_with_the_package(): void
    {
        $source = $this->database();
        $editorial = new EditorialService($source);
        $id = $editorial->create('Artigo com editoria', 'artigo-com-editoria', 'Resumo', '', '', '', 'article');
        $editorial->replaceDraftBlocks($id, 'pt', [
            ['type' => 'text', 'data' => ['body' => "Texto **formatado**.\n\n- item", 'format' => 'markdown']],
            ['type' => 'reference', 'data' => ['title' => 'Fonte', 'url' => 'https://example.org']],
        ]);
        $editorial->publish($id);
        (new ArticleSections($source))->assign($id, 'seguranca-teste');

        $package = (new ContentPackageService($source))->exportPublishedPage($id);
        self::assertNotNull($package);

        $target = $this->database();
        $result = (new ContentPackageService($target))->import($package['content']);
        self::assertTrue($result['imported'], implode('; ', $result['errors']));
        self::assertSame('seguranca-teste', (new ArticleSections($target))->sectionFor($id));
        $format = $target->prepare("SELECT json_extract(b.data,'$.format') FROM blocks b JOIN page_revisions r ON r.id=b.page_revision_id WHERE r.page_id=? AND b.type='text'");
        $format->execute([$id]);
        self::assertSame('markdown', $format->fetchColumn());
    }

    public function test_preview_rejects_a_section_missing_at_the_destination(): void
    {
        $source = $this->database();
        $editorial = new EditorialService($source);
        $id = $editorial->create('Artigo órfão', 'artigo-orfao', '', '', '', '', 'article');
        $editorial->replaceDraftBlocks($id, 'pt', [['type' => 'text', 'data' => ['body' => 'Texto']]]);
        $editorial->publish($id);
        (new ArticleSections($source))->save(null, ['slug' => 'so-na-origem', 'title_pt' => 'A', 'title_en' => 'A', 'title_es' => 'A', 'blocked' => '0']);
        (new ArticleSections($source))->assign($id, 'so-na-origem');

        $package = (new ContentPackageService($source))->exportPublishedPage($id);
        $preview = (new ContentPackageService($this->database()))->preview($package['content']);

        self::assertFalse($preview['valid']);
        self::assertStringContainsString('so-na-origem', implode(' ', $preview['errors']));
    }
}
