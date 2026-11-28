<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\ContentPackageService;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Content\PageEditorialReview;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Core\Security\CsrfToken;

/**
 * Protects the public dates contract: creation comes from the first published revision and survives
 * republishing; the editorial review date changes only through an explicit, protected editor action.
 *
 * Protege o contrato das datas públicas: a criação vem da primeira revisão publicada e sobrevive
 * a republicações; a data de revisão editorial só muda por uma ação explícita e protegida do editor.
 */
final class PageEditorialReviewTest extends TestCase
{
    private string $databasePath;
    private App $app;
    private EditorialService $editorial;
    private PageEditorialReview $reviews;

    protected function setUp(): void
    {
        $this->databasePath = tempnam(sys_get_temp_dir(), 'usinadocs-review-');
        $db = Database::connect($this->databasePath);
        Schema::migrate($db, dirname(__DIR__));
        Schema::seed($db);
        $this->editorial = new EditorialService($db);
        $this->reviews = new PageEditorialReview($db);
        $this->app = AppFactory::create(dirname(__DIR__), $this->databasePath);
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        unlink($this->databasePath);
    }

    public function test_reference_pages_show_an_immutable_creation_date_and_no_review_until_recorded(): void
    {
        // Non-article pages previously had no public date. Creation now comes from the first published revision.
        // Páginas que não são artigos não tinham data pública. A criação agora vem da primeira revisão publicada.
        $id = $this->editorial->create('Referência', 'referencia', 'Resumo', 'Texto', '', '', 'reference');
        $this->editorial->publish($id);
        $first = (string) $this->body('/pt/p/referencia');
        self::assertStringContainsString('Página criada em <time datetime=', $first);
        self::assertStringNotContainsString('Última revisão editorial em', $first);
        preg_match('/Página criada em <time datetime="([^"]+)"/', $first, $created);

        // Republishing is a technical update: the creation date stays and no review is claimed.
        // Republicar é uma atualização técnica: a data de criação permanece e nenhuma revisão é declarada.
        $this->editorial->createRevision($id);
        $this->editorial->updateDraft($id, 'Referência', 'Resumo', 'Texto corrigido', '');
        $this->editorial->publish($id);
        $second = $this->body('/pt/p/referencia');
        self::assertStringContainsString('Página criada em <time datetime="'.$created[1].'"', $second);
        self::assertStringNotContainsString('Última revisão editorial em', $second);

        $this->reviews->record($id, '2026-11-28T15:30:00-03:00');
        self::assertSame('2026-11-28T18:30:00+00:00', $this->reviews->of($id));
        self::assertStringContainsString('Última revisão editorial em <time datetime="2026-11-28T18:30:00+00:00">28/11/2026', $this->body('/pt/p/referencia'));
    }

    public function test_articles_show_the_review_inside_their_byline(): void
    {
        $this->reviews->record('page-welcome', '2026-11-28T18:30:00+00:00');
        self::assertStringContainsString('Última revisão editorial em <time datetime="2026-11-28T18:30:00+00:00">', $this->body('/pt/p/bem-vindo'));
    }

    public function test_review_requires_a_published_edition_and_a_complete_timestamp(): void
    {
        $draft = $this->editorial->create('Rascunho', 'rascunho', '', '', '', '', 'reference');
        try {
            $this->reviews->record($draft);
            self::fail('A draft-only page must not accept an editorial review.');
        } catch (InvalidArgumentException) {
            self::assertNull($this->reviews->of($draft));
        }
        self::assertFalse(PageEditorialReview::isTimestamp('2026-11-28'));
        self::assertFalse(PageEditorialReview::isTimestamp('2026-11-28T18:30:00'));
        self::assertTrue(PageEditorialReview::isTimestamp('2026-11-28T18:30:00Z'));
        $this->expectException(InvalidArgumentException::class);
        $this->reviews->record('page-welcome', 'ontem');
    }

    public function test_only_editors_with_a_valid_token_can_record_a_review(): void
    {
        $path = '/admin/pages/page-welcome/editorial-review';
        self::assertSame(403, $this->app->handle($this->request('POST', $path))->getStatusCode());
        $_SESSION = ['user' => ['role' => 'editor']];
        self::assertSame(403, $this->app->handle($this->request('POST', $path))->getStatusCode());
        self::assertNull($this->reviews->of('page-welcome'));

        // The server sets the time; a submitted date is ignored, so a form cannot backdate a review.
        // O servidor define o horário; uma data enviada é ignorada, então um formulário não pode retroagir a revisão.
        $response = $this->app->handle($this->request('POST', $path)->withParsedBody(['csrf' => CsrfToken::current(), 'reviewed_at' => '2001-01-01T00:00:00Z']));
        self::assertSame(303, $response->getStatusCode());
        self::assertStringEndsWith('#revisao', $response->getHeaderLine('Location'));
        self::assertNotNull($this->reviews->of('page-welcome'));
        self::assertStringStartsNotWith('2001', (string) $this->reviews->of('page-welcome'));
        self::assertStringContainsString('Última revisão: <time', (string) $this->app->handle($this->request('GET', '/admin/pages/page-welcome/release'))->getBody());
    }

    public function test_content_package_round_trips_the_review_date(): void
    {
        $this->reviews->record('page-welcome', '2026-11-28T18:30:00+00:00');
        $package = (new ContentPackageService(Database::connect($this->databasePath)))->exportPublishedPage('page-welcome');
        self::assertNotNull($package);

        $targetPath = tempnam(sys_get_temp_dir(), 'usinadocs-review-target-');
        try {
            $target = Database::connect($targetPath);
            Schema::migrate($target, dirname(__DIR__));
            $target->exec("INSERT INTO sites (id, slug, name) VALUES ('site-target', 'target', 'Target')");
            $target->exec("INSERT INTO languages (code, name, native_name) VALUES ('pt', 'Portuguese', 'Português'), ('en', 'English', 'English'), ('es', 'Spanish', 'Español')");
            $result = (new ContentPackageService($target))->import($package['content']);
            self::assertTrue($result['imported'], implode('; ', $result['errors']));
            self::assertSame('2026-11-28T18:30:00+00:00', (new PageEditorialReview($target))->of('page-welcome'));
        } finally {
            unlink($targetPath);
        }
    }

    private function body(string $path): string
    {
        $response = $this->app->handle($this->request('GET', $path));
        self::assertSame(200, $response->getStatusCode());

        return (string) $response->getBody();
    }

    private function request(string $method, string $path): ServerRequestInterface
    {
        return (new ServerRequestFactory())->createServerRequest($method, 'https://docs.example.test'.$path);
    }
}
