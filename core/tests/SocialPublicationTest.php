<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Core\Security\CsrfToken;
use UsinaDocs\Core\Social\SocialPublication;
use UsinaDocs\Core\Social\SocialPublisher;

final class SocialPublicationTest extends TestCase
{
    public function test_publication_queues_once_respects_opt_out_and_stops_ambiguous_delivery(): void
    {
        // Exercise the real editorial transition and claims, with no provider connection.
        // Exercita a transição editorial real e as reservas, sem conexão com provedores.
        $db = Database::connect(':memory:');
        Schema::migrate($db, dirname(__DIR__));
        Schema::seed($db);
        $editor = new EditorialService($db);
        $social = new SocialPublication($db);
        $social->saveChannel('linkedin', 'pt', true, '100');
        $social->saveChannel('facebook', 'pt', true, '200');
        $page = $editor->create('Teste #1', 'artigo', 'Resumo', 'Texto', '', '', 'article');
        $optOut = $editor->create('Privado', 'privado', '', 'Texto', '', '', 'article');
        $social->setOptOut($optOut,true);
        $db->beginTransaction();
        $editor->publish($page);
        $db->rollBack();
        self::assertSame([], $social->recent());
        $editor->publish($page);
        $editor->publish($optOut);
        $editor->createLocalizedRevision($page,'pt');
        $editor->publish($page);
        Schema::migrate($db,dirname(__DIR__));
        self::assertCount(4,$social->recent());
        self::assertSame(2,(int)$db->query("SELECT COUNT(*) FROM social_posts WHERE status='skipped'")->fetchColumn());

        $env = ['FB_PAGE_ID'=>'200','FB_PAGE_ACCESS_TOKEN'=>'test-token','FB_API_VERSION'=>'v27.0','LI_ENABLED'=>'false'];
        $publisher = new SocialPublisher($social);
        $requests = [];
        $transient = true;
        $transport = static function ($method,$url,$headers,$body) use (&$requests,&$transient): array {
            $requests[] = [$method,$url,$body];
            return $method === 'GET' ? ['status'=>200,'body'=>'{"id":"200","name":"Company"}','headers'=>[]]
                : ['status'=>$transient ? 429 : 200,'body'=>$transient ? '{}' : '{"id":"200_123"}','headers'=>[]];
        };
        $oauth = new \UsinaDocs\Core\Social\LinkedInOAuth($db,$env);
        $publisher->run('https://news.example.test',$env,$oauth,$transport);
        self::assertSame(1,(int)$db->query("SELECT attempts FROM social_posts WHERE network='facebook' AND status='pending'")->fetchColumn());
        self::assertSame('pending_approval',$db->query("SELECT error_message FROM social_posts WHERE network='linkedin' AND status='pending'")->fetchColumn());
        self::assertCount(1,array_filter($requests,static fn($r)=>$r[0]==='POST'));
        $publisher->run('https://news.example.test',$env,$oauth,$transport);
        self::assertCount(1,array_filter($requests,static fn($r)=>$r[0]==='POST'));
        $db->exec("UPDATE social_posts SET next_attempt_at=0 WHERE network='facebook'");
        $transient=false;
        $publisher->run('https://news.example.test',$env,$oauth,$transport);
        $publisher->run('https://news.example.test',$env,$oauth,$transport);
        self::assertCount(2,array_filter($requests,static fn($r)=>$r[0]==='POST'));
        self::assertSame('200_123',$db->query("SELECT remote_id FROM social_posts WHERE network='facebook' AND status='sent'")->fetchColumn());
        $social->retryRejected($page,'facebook');
        self::assertSame([], $social->pending('facebook'));
        self::assertFalse($social->claim($page,'facebook','200'));

        $uncertain = $editor->create('Incerto','incerto','','Texto','','','article');
        $editor->publish($uncertain);
        self::assertTrue($social->claim($uncertain,'facebook','200'));
        self::assertFalse($social->claim($uncertain,'facebook','200'));
        $social->retryRejected($uncertain,'facebook');
        self::assertSame([], $social->pending('facebook'));
    }

    public function test_rollout_holds_old_backlog_only_once(): void
    {
        // Emulate the first deployment with a queued article and then a second migration.
        // Simula a primeira implantação com artigo em fila e depois uma segunda migração.
        $db = Database::connect(':memory:');
        Schema::migrate($db,dirname(__DIR__));
        Schema::seed($db);
        $db->exec("DELETE FROM social_rollout_checkpoint");
        $editor = new EditorialService($db);
        $social = new SocialPublication($db);
        $social->saveChannel('facebook','pt',true,'200');
        $old = $editor->create('Antigo','antigo','','Texto','','','article');
        $editor->publish($old);
        Schema::migrate($db,dirname(__DIR__));
        self::assertSame('rollout_review',$social->recent()[0]['error_message']);
        self::assertSame([], $social->pending('facebook'));
        $new = $editor->create('Novo','novo','','Texto','','','article');
        $editor->publish($new);
        Schema::migrate($db,dirname(__DIR__));
        self::assertSame([$new],array_column($social->pending('facebook'),'page_id'));
        $social->retryRejected($old,'facebook');
        self::assertSame([$new], array_column($social->pending('facebook'),'page_id'));
        // A mutable retry status cannot remove the separate historical hold.
        // Um estado mutável de tentativa não remove a retenção histórica independente.
        $db->prepare("UPDATE social_deliveries SET state='pending' WHERE page_id=?")->execute([$old]);
        $db->prepare("UPDATE social_posts SET status='pending',error_message=NULL WHERE article_id=?")->execute([$old]);
        self::assertFalse($social->claim($old,'facebook','200'));
        self::assertSame([$new],array_column($social->pending('facebook'),'page_id'));

        self::assertTrue($social->claim($new,'facebook','200'));
        $social->finish($new,'facebook',['ok'=>false,'error'=>'http_403','remote_id'=>null,'url'=>null,'retryable'=>false,'uncertain'=>false]);
        $social->retryRejected($new,'facebook');
        self::assertSame([$new],array_column($social->pending('facebook'),'page_id'));
    }

    public function test_public_articles_share_localized_permalinks_and_channel_settings_require_an_administrator(): void
    {
        // Verify the public HTML and administrator boundary with the same router and CSRF middleware as production.
        // Verifica o HTML público e o limite de administração com as mesmas rotas e middleware CSRF de produção.
        $path = tempnam(sys_get_temp_dir(), 'usinadocs-social-');
        try {
            $db = Database::connect($path);
            Schema::migrate($db, dirname(__DIR__));
            Schema::seed($db);
            $editor = new EditorialService($db);
            $editor->createTranslation('page-welcome', 'en', 'welcome');
            $editor->publishLocalized('page-welcome', 'en');
            $editor->createTranslation('page-welcome', 'es', 'bienvenido');
            $editor->publishLocalized('page-welcome', 'es');
            $app = AppFactory::create(dirname(__DIR__), $path);
            $factory = new ServerRequestFactory();
            $request = static fn ($method, $url) => $factory->createServerRequest($method, 'https://news.example.test'.$url);
            $_SESSION = [];

            foreach (['/pt/p/bem-vindo' => 'Copiar link', '/en/p/welcome' => 'Copy link', '/es/p/bienvenido' => 'Copiar enlace'] as $url => $label) {
                $response = $app->handle($request('GET', $url.'?utm_source=example'));
                self::assertSame(200, $response->getStatusCode());
                $html = (string) $response->getBody();
                self::assertStringContainsString('rel="canonical" href="https://news.example.test'.$url.'"', $html);
                self::assertStringContainsString('>'.$label.'</button>', $html);
                self::assertStringContainsString('https://wa.me/?text=', $html);
                self::assertStringContainsString('https://www.linkedin.com/sharing/share-offsite/', $html);
                self::assertStringContainsString('https://www.facebook.com/sharer/sharer.php', $html);
            }

            $settings = $request('GET', '/admin/social');
            self::assertSame(403, $app->handle($settings)->getStatusCode());
            $_SESSION['user'] = ['role' => 'editor'];
            self::assertSame(403, $app->handle($settings)->getStatusCode());
            $post = $request('POST', '/admin/social/linkedin');
            self::assertSame(403, $app->handle($request('GET', '/linkedin/callback'))->getStatusCode());
            self::assertSame(403, $app->handle($post->withParsedBody([
                'csrf' => CsrfToken::current(), 'enabled' => '1', 'language' => 'en',
            ]))->getStatusCode());
            $_SESSION['user'] = ['role' => 'administrator'];
            $response = $app->handle($settings);
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('Redes sociais', (string) $response->getBody());
            self::assertSame('/admin/social?oauth=error', $app->handle($request('GET','/linkedin/callback'))->getHeaderLine('Location'));
            self::assertSame(403, $app->handle($post->withParsedBody(['enabled' => '1', 'language' => 'en']))->getStatusCode());
            $invalid = $app->handle($post->withParsedBody([
                'csrf' => CsrfToken::current(), 'enabled' => '1', 'language' => 'en', 'destination' => 'not-an-id',
            ]));
            self::assertSame('/admin/social?error=destination', $invalid->getHeaderLine('Location'));
            self::assertSame(303, $app->handle($post->withParsedBody([
                'csrf' => CsrfToken::current(), 'enabled' => '1', 'language' => 'en', 'destination' => '12345',
            ]))->getStatusCode());
            self::assertSame(['language_code' => 'en', 'enabled' => 1, 'destination_id' => '12345'], (new SocialPublication($db))->channels()['linkedin']);
            self::assertStringContainsString('https://www.linkedin.com/company/12345/', (string) $app->handle($settings)->getBody());
        } finally {
            $_SESSION = [];
            unlink($path);
        }
    }
}
