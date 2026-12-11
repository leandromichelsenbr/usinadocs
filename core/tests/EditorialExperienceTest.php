<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\ArticleEditorial;
use UsinaDocs\Core\Content\ArticleSections;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;

/**
 * EN: Protects separation, localized relationships and the absence of misleading low engagement counters.
 * PT: Protege a separação, os vínculos localizados e a ausência de contadores baixos que confundem leitores.
 */
final class EditorialExperienceTest extends TestCase
{
    public function test_home_and_article_resolve_public_guides_without_repetition(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'editorial-');
        $old = $_ENV;
        try {
            $db = Database::connect($path);
            Schema::migrate($db, dirname(__DIR__));
            Schema::seed($db);
            $ed = new EditorialService($db);
            $meta = new ArticleEditorial($db);
            $sections = new ArticleSections($db);
            $sections->save(null, ['slug'=>'infra', 'title_pt'=>'Infra', 'title_en'=>'Infra', 'title_es'=>'Infra']);
            $guide = $ed->create('Guia duradouro', 'guia-duradouro', 'Uma explicação.', 'Um texto.', '', '', 'article');
            $sections->assign($guide, 'infra');
            $meta->save($guide, 'guide');
            $ed->publish($guide);
            $story = $ed->create('Notícia recente', 'noticia-recente', 'Uma notícia.', 'Um texto.', '', '', 'article');
            $sections->assign($story, 'infra');
            $meta->save($story, 'news', $guide);
            $ed->publish($story);
            $_ENV['USINADOCS_NEWS_HOME'] = '1';
            $_ENV['USINADOCS_PUBLIC_ORIGIN'] = 'https://example.test';
            $_SESSION = [];
            $app = AppFactory::create(dirname(__DIR__), $path);
            $request = new ServerRequestFactory();
            $home = (string) $app->handle($request->createServerRequest('GET', '/'))->getBody();
            self::assertStringContainsString('Guias de referência', $home);
            self::assertSame(1, substr_count($home, '>Guia duradouro</a>'));
            self::assertSame(1, substr_count($home, '>Notícia recente</a>'));
            self::assertStringNotContainsString('comentários aprovados', $home);
            $page = (string) $app->handle($request->createServerRequest('GET', '/pt/p/noticia-recente'))->getBody();
            self::assertStringContainsString('Entenda o conceito', $page);
            self::assertStringContainsString('/pt/p/guia-duradouro', $page);
            self::assertStringContainsString('NewsArticle', $page);
            self::assertStringContainsString('min de leitura', $page);
            // EN: Never point an untranslated article at a Portuguese guide without labeling it.\n            // PT: Nunca aponta uma tradução para o guia em português sem informar o idioma.
            $ed->createTranslation($story, 'en', 'recent-news');
            $ed->updateLocalizedDraft($story, 'en', 'Recent news', 'Summary', 'Text', '');
            $ed->publishLocalized($story, 'en');
            $english = (string) $app->handle($request->createServerRequest('GET', '/en/p/recent-news'))->getBody();
            self::assertStringNotContainsString('guia-duradouro', $english);
        } finally {
            $_ENV = $old;
            $_SESSION = [];
            @unlink($path);
        }
    }
}
