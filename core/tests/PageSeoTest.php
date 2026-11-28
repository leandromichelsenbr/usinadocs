<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Content\PageEditorialReview;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;

/**
 * Protects the search metadata contract (P6): valid JSON-LD built only from visible data, a canonical URL on every
 * content type, reciprocal hreflang alternates with x-default that match the sitemap, and an inert script element.
 *
 * Protege o contrato dos metadados de busca (P6): JSON-LD válido montado só com dados visíveis, URL canônica em todo
 * tipo de conteúdo, alternativas hreflang recíprocas com x-default que coincidem com o sitemap e um script inofensivo.
 */
final class PageSeoTest extends TestCase
{
    private const ORIGIN = 'https://docs.example.test';

    private string $path;
    private array $env;
    private EditorialService $editorial;

    protected function setUp(): void
    {
        $this->env = $_ENV;
        $_ENV['USINADOCS_PUBLIC_ORIGIN'] = self::ORIGIN;
        $this->path = tempnam(sys_get_temp_dir(), 'usinadocs-seo-');
        $db = Database::connect($this->path);
        Schema::migrate($db, dirname(__DIR__));
        Schema::seed($db);
        $this->editorial = new EditorialService($db);
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_ENV = $this->env;
        $_SESSION = [];
        unlink($this->path);
    }

    public function test_alternates_are_reciprocal_with_x_default_and_match_the_sitemap(): void
    {
        $page = $this->editorial->create('Referência', 'referencia', 'Resumo', 'Texto', '', '', 'reference');
        $this->editorial->publish($page);
        $this->editorial->createTranslation($page, 'en', 'reference');
        $this->editorial->publishLocalized($page, 'en');

        $expected = [
            'en' => self::ORIGIN.'/en/p/reference',
            'pt' => self::ORIGIN.'/pt/p/referencia',
            // Portuguese is the original edition, so it serves readers of any other language.
            // O português é a edição original, por isso atende leitores de qualquer outro idioma.
            'x-default' => self::ORIGIN.'/pt/p/referencia',
        ];
        foreach (['/pt/p/referencia', '/en/p/reference'] as $path) {
            $html = $this->html($path);
            self::assertStringContainsString('<link rel="canonical" href="'.self::ORIGIN.$path.'">', $html);
            self::assertSame($expected, $this->alternates($html));
        }

        // The sitemap is unchanged and lists the same editions, without x-default.
        // O sitemap fica inalterado e lista as mesmas edições, sem x-default.
        $sitemap = $this->html('/sitemap.xml');
        foreach (['pt', 'en'] as $language) {
            self::assertStringContainsString('<xhtml:link rel="alternate" hreflang="'.$language.'" href="'.$expected[$language].'"/>', $sitemap);
        }
        self::assertStringNotContainsString('x-default', $sitemap);
    }

    public function test_single_edition_has_a_canonical_and_no_alternates(): void
    {
        $html = $this->html('/pt/p/bem-vindo');
        self::assertStringContainsString('<link rel="canonical" href="'.self::ORIGIN.'/pt/p/bem-vindo">', $html);
        self::assertSame([], $this->alternates($html));
        self::assertSame(1, substr_count($html, 'rel="canonical"'));
    }

    public function test_article_json_ld_uses_only_visible_data(): void
    {
        $html = $this->html('/pt/p/bem-vindo');
        [$article, $breadcrumb] = $this->jsonLd($html);
        self::assertSame('https://schema.org', $article['@context']);
        self::assertSame('Article', $article['@type']);
        self::assertSame('Bem-vindo ao Usina Docs', $article['headline']);
        self::assertSame('Uma base leve para documentação e aprendizado.', $article['description']);
        self::assertSame('pt', $article['inLanguage']);
        self::assertSame(self::ORIGIN.'/pt/p/bem-vindo', $article['url']);
        // The published date is the one the byline shows; with no update and no review there is no modification date.
        // A data de publicação é a mostrada na assinatura; sem atualização nem revisão não há data de modificação.
        self::assertStringContainsString('<time datetime="'.$article['datePublished'].'"', $html);
        self::assertArrayNotHasKey('dateModified', $article);
        self::assertArrayNotHasKey('author', $article);
        self::assertSame('Usina Docs', $article['publisher']['name']);

        self::assertSame('BreadcrumbList', $breadcrumb['@type']);
        self::assertSame([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Usina Docs', 'item' => self::ORIGIN.'/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Bem-vindo ao Usina Docs', 'item' => self::ORIGIN.'/pt/p/bem-vindo'],
        ], $breadcrumb['itemListElement']);
    }

    public function test_technical_pages_are_tech_articles_modified_only_by_an_editorial_review(): void
    {
        $db = Database::connect($this->path);
        $page = $this->editorial->create('AllTrim', 'alltrim', '', 'Texto', '', '', 'function');
        $this->editorial->publish($page);
        // A technical republish is not shown to readers as a change, so it is not announced either.
        // Uma republicação técnica não aparece ao leitor como alteração, então também não é anunciada.
        $this->editorial->createRevision($page);
        $this->editorial->updateDraft($page, 'AllTrim', '', 'Texto corrigido', '');
        $this->editorial->publish($page);
        [$data] = $this->jsonLd($this->html('/pt/p/alltrim'));
        self::assertSame('TechArticle', $data['@type']);
        self::assertArrayNotHasKey('description', $data);
        self::assertArrayNotHasKey('dateModified', $data);

        (new PageEditorialReview($db))->record($page, '2026-11-28T18:30:00+00:00');
        $html = $this->html('/pt/p/alltrim');
        [$data] = $this->jsonLd($html);
        self::assertSame('2026-11-28T18:30:00+00:00', $data['dateModified']);
        self::assertStringContainsString('<time datetime="2026-11-28T18:30:00+00:00">', $html);
    }

    public function test_script_element_stays_inert_with_hostile_titles(): void
    {
        $page = $this->editorial->create('Fim </script><script>alert(1)</script>', 'hostil', '', 'Texto', '', '', 'reference');
        $this->editorial->publish($page);
        $html = $this->html('/pt/p/hostil');
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
        self::assertStringNotContainsString('<', $match[1]);
        self::assertSame('Fim </script><script>alert(1)</script>', $this->jsonLd($html)[0]['headline']);
    }

    public function test_metadata_is_omitted_without_a_valid_public_origin(): void
    {
        unset($_ENV['USINADOCS_PUBLIC_ORIGIN']);
        $app = AppFactory::create(dirname(__DIR__), $this->path);
        $html = (string) $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/pt/p/bem-vindo'))->getBody();
        self::assertStringNotContainsString('application/ld+json', $html);
        self::assertStringNotContainsString('rel="canonical"', $html);
    }

    private function html(string $path): string
    {
        $app = AppFactory::create(dirname(__DIR__), $this->path);
        $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', 'https://incoming.example.test'.$path));
        self::assertSame(200, $response->getStatusCode());

        return (string) $response->getBody();
    }

    private function alternates(string $html): array
    {
        preg_match_all('#<link rel="alternate" hreflang="([^"]+)" href="([^"]+)">#', $html, $matches);
        $alternates = array_combine($matches[1], $matches[2]);
        ksort($alternates);

        return $alternates;
    }

    private function jsonLd(string $html): array
    {
        self::assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match));

        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    }
}
