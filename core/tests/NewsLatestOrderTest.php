<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\ArticleEditorial;
use UsinaDocs\Core\Content\ArticleSections;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Content\NewsFeaturedArticle;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;

/** EN: A pinned old story must not displace chronological news or bypass profile filters.
 *  PT: Um destaque antigo não pode alterar a ordem cronológica nem ignorar os filtros de perfil. */
final class NewsLatestOrderTest extends TestCase
{
    public function test_pinned_lead_is_separate_from_recent_news(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'latest-');
        $old = $_ENV;
        try {
            $db = Database::connect($path);
            Schema::migrate($db, dirname(__DIR__));
            Schema::seed($db);
            $editor = new EditorialService($db);
            $sections = new ArticleSections($db);
            $editorial = new ArticleEditorial($db);
            foreach (['protheus-erp', 'linux'] as $slug) {
                $sections->save(null, ['slug'=>$slug, 'title_pt'=>$slug, 'title_en'=>$slug, 'title_es'=>$slug]);
            }
            $ids = [];
            foreach ([['Old lead', 'old-lead', 'protheus-erp', '2026-12-01 12:00:00'], ['Middle news', 'middle-news', 'linux', '2026-12-02 12:00:00'], ['Newest news', 'newest-news', 'linux', '2026-12-03 12:00:00']] as [$title, $slug, $section, $date]) {
                $id = $editor->create($title, $slug, '', 'Text.', '', '', 'article');
                $sections->assign($id, $section);
                $editorial->save($id, 'news');
                $editor->publish($id);
                $db->prepare("UPDATE page_revisions SET published_at=? WHERE id=(SELECT published_revision_id FROM page_localizations WHERE page_id=? AND language_code='pt')")->execute([$date, $id]);
                $ids[] = $id;
            }
            (new NewsFeaturedArticle($db))->select($ids[0]);
            $_ENV['USINADOCS_NEWS_HOME'] = '1';
            $_SESSION = [];
            $app = AppFactory::create(dirname(__DIR__), $path);
            $factory = new ServerRequestFactory();
            // EN: Exercise all interface languages, including Portuguese fallback for missing translations.
            // PT: Exercita os três idiomas, inclusive a alternativa em português quando não há tradução.
            foreach (['pt'=>'Destaque editorial', 'en'=>'Editorial highlight', 'es'=>'Destacado editorial'] as $lang=>$label) {
                $response = $app->handle($factory->createServerRequest('GET', '/')->withQueryParams(['lang'=>$lang]));
                $html = (string) $response->getBody();
                self::assertStringContainsString($label, $html);
                self::assertSame(1, substr_count($html, '>Old lead</a>'));
                $latest = substr($html, strpos($html, 'id="ultimas"'));
                self::assertStringNotContainsString('>Old lead</a>', $latest);
                self::assertLessThan(strpos($latest, '>Middle news</a>'), strpos($latest, '>Newest news</a>'));
            }
            // EN: If a selected lead is outside a profile, its newest matching story becomes the lead.
            // PT: Se o destaque estiver fora do perfil, a notícia mais recente desse perfil assume o destaque.
            $infra = (string) $app->handle($factory->createServerRequest('GET', '/')->withQueryParams(['profile'=>'infra-hardware']))->getBody();
            self::assertStringNotContainsString('>Old lead</a>', $infra);
            self::assertSame(1, substr_count($infra, '>Newest news</a>'));
            self::assertLessThan(strpos($infra, 'id="ultimas"'), strpos($infra, '>Newest news</a>'));
        } finally {
            $_ENV = $old;
            $_SESSION = [];
            @unlink($path);
        }
    }
}
