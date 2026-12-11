<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\ArticleSections;
use UsinaDocs\Core\Content\ArticleEditorial;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Content\NewsFeaturedArticle;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Core\Security\CsrfToken;

/** EN: A featured story must stay visible and profiles must filter before choosing the lead.
 *  PT: O destaque deve permanecer visível e os perfis devem filtrar antes de escolher a chamada principal. */
final class NewsProfilesTest extends TestCase
{
    public function test_feature_and_profiles_respect_visibility_and_sections(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'profiles-'); $old = $_ENV;
        try {
            $db = Database::connect($path); Schema::migrate($db, dirname(__DIR__)); Schema::seed($db);
            $ed = new EditorialService($db); $sections = new ArticleSections($db); $meta = new ArticleEditorial($db);
            foreach (['protheus-erp', 'linux'] as $slug) $sections->save(null, ['slug'=>$slug, 'title_pt'=>$slug, 'title_en'=>$slug, 'title_es'=>$slug]);
            $erp = $ed->create('ERP selection', 'erp-selection', '', 'Text.', '', '', 'article');
            $sections->assign($erp, 'protheus-erp'); $meta->save($erp, 'news'); $ed->publish($erp);
            $linux = $ed->create('Linux selection', 'linux-selection', '', 'Text.', '', '', 'article');
            $sections->assign($linux, 'linux'); $meta->save($linux, 'news'); $ed->publish($linux);
            $featured = new NewsFeaturedArticle($db); $featured->select($erp);
            $_ENV['USINADOCS_NEWS_HOME'] = '1'; $_SESSION = [];
            $app = AppFactory::create(dirname(__DIR__), $path); $factory = new ServerRequestFactory();
            $request = static fn(string $query) => $factory->createServerRequest('GET', '/')->withQueryParams($query === '' ? [] : ['profile'=>$query]);
            // EN: Selecting the lead is an authenticated, CSRF-protected newsroom action.
            // PT: Selecionar o destaque é uma ação da redação autenticada e protegida por CSRF.
            $post = $factory->createServerRequest('POST', '/admin/pages/'.$linux.'/featured');
            self::assertSame(403, $app->handle($post->withParsedBody(['featured'=>'1']))->getStatusCode());
            $_SESSION = ['user'=>['role'=>'editor']];
            self::assertSame(303, $app->handle($post->withParsedBody(['csrf'=>CsrfToken::current(),'featured'=>'1']))->getStatusCode());
            self::assertSame($linux, $featured->current());
            $featured->select($erp);
            $all = (string)$app->handle($request(''))->getBody();
            self::assertLessThan(strpos($all, '>Linux selection</a>'), strpos($all, '>ERP selection</a>'));
            $infra = (string)$app->handle($request('infra-hardware'))->getBody();
            self::assertStringContainsString('>Linux selection</a>', $infra);
            self::assertStringNotContainsString('>ERP selection</a>', $infra);
            $dev = (string)$app->handle($request('dev-erp'))->getBody();
            self::assertStringContainsString('>ERP selection</a>', $dev);
            self::assertStringNotContainsString('>Linux selection</a>', $dev);
            $featured->clear($linux); self::assertSame($erp, $featured->current());
            $db->prepare('INSERT INTO hidden_articles(page_id) VALUES(?)')->execute([$erp]);
            $hidden = (string)$app->handle($request(''))->getBody();
            self::assertStringNotContainsString('>ERP selection</a>', $hidden);
            self::assertStringContainsString('>Linux selection</a>', $hidden);
            $this->expectException(\InvalidArgumentException::class); $featured->select($erp);
        } finally { $_ENV = $old; $_SESSION = []; @unlink($path); }
    }
}
