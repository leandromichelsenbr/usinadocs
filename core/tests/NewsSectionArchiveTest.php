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

final class NewsSectionArchiveTest extends TestCase
{
    public function test_archives_keep_featured_articles_and_localize_without_filtering_dev_erp_out(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'section-archive-');
        $old = $_ENV;
        try {
            $root = dirname(__DIR__);
            $db = Database::connect($path);
            Schema::migrate($db, $root);
            Schema::seed($db);
            $editorial = new EditorialService($db);
            $sections = new ArticleSections($db);
            $meta = new ArticleEditorial($db);
            $slug = 'reforma-tributaria';
            $titles = ['slug'=>$slug, 'title_pt'=>'Reforma tributária', 'title_en'=>'Tax reform', 'title_es'=>'Reforma tributaria'];
            $sections->save(null, $titles);

            // EN: Two guides and two news items fit in the home highlights. All must still appear in their archive.
            // PT: Dois guias e duas notícias cabem nos destaques da capa. Todos devem aparecer também no arquivo.
            foreach (['guide','guide','news','news'] as $n => $kind) {
                $page = $editorial->create("Caso $n", "caso-$n", '', 'Text.', '', '', 'article');
                $sections->assign($page, $slug);
                $meta->save($page, $kind);
                $editorial->publish($page);
                foreach (['en'=>'Case', 'es'=>'Ejemplo'] as $language => $title) {
                    $editorial->createTranslation($page, $language, strtolower($title)."-$n");
                    $editorial->updateLocalizedDraft($page, $language, "$title $n", '', 'Text.', '');
                    $editorial->publishLocalized($page, $language);
                }
            }

            $_ENV['USINADOCS_NEWS_HOME'] = '1';
            $_SESSION = [];
            $app = AppFactory::create($root, $path);
            $request = static fn(array $query) => (new ServerRequestFactory())->createServerRequest('GET', '/')->withQueryParams($query);
            $dev = (string) $app->handle($request(['profile'=>'dev-erp','lang'=>'pt']))->getBody();
            self::assertStringContainsString('Caso 0</a>', $dev);
            self::assertStringContainsString('id="editoria-reforma-tributaria"', $dev);
            self::assertStringContainsString('Ver todos da editoria', $dev);
            self::assertSame(1, substr_count($dev, 'Caso 0</a>'));
            self::assertDoesNotMatchRegularExpression('/id="editoria-reforma-tributaria"[^>]*>[^<]*<h3.*?Ainda sem matérias/s', $dev);
            $infra = (string) $app->handle($request(['profile'=>'infra-hardware','lang'=>'pt']))->getBody();
            self::assertStringNotContainsString('Caso 0</a>', $infra);
            foreach (['pt'=>'Caso', 'en'=>'Case', 'es'=>'Ejemplo'] as $lang => $title) {
                $res = $app->handle($request(['section'=>$slug,'lang'=>$lang,'profile'=>'infra-hardware']));
                $html = (string) $res->getBody();
                self::assertSame(200, $res->getStatusCode());
                foreach (range(0, 3) as $n) {
                    self::assertSame(1, substr_count($html, ">$title $n</a>"));
                    self::assertStringContainsString('/'.$lang.'/p/'.strtolower($title)."-$n", $html);
                }
                self::assertStringContainsString('section=reforma-tributaria', $html);
            }
            // EN: Direct archive URLs cannot expose a section blocked by the newsroom.
            // PT: URLs diretas do arquivo não podem exibir uma editoria bloqueada pela redação.
            $sections->save($slug, $titles + ['blocked'=>'1']);
            self::assertSame(404, $app->handle($request(['section'=>$slug]))->getStatusCode());
            self::assertSame(404, $app->handle($request(['section'=>['invalid']]))->getStatusCode());
        } finally {
            $_ENV = $old;
            $_SESSION = [];
            @unlink($path);
        }
    }
}
