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
use UsinaDocs\Core\Content\PagePublicStatus;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Core\Security\CsrfToken;

/**
 * Protects the public status contract: one status per page shared by all editions,
 * a visible reader notice, protected editing and lossless content-package transfer.
 *
 * Protege o contrato da situação pública: uma situação por página compartilhada pelas edições,
 * aviso visível ao leitor, edição protegida e transferência sem perda pelo pacote de conteúdo.
 */
final class PagePublicStatusTest extends TestCase
{
    private const PT = '/pt/p/bem-vindo';
    private const EN = '/en/p/welcome';

    private string $databasePath;
    private App $app;
    private PagePublicStatus $status;

    protected function setUp(): void
    {
        $this->databasePath = tempnam(sys_get_temp_dir(), 'usinadocs-status-');
        $db = Database::connect($this->databasePath);
        Schema::migrate($db, dirname(__DIR__));
        Schema::seed($db);
        $editorial = new EditorialService($db);
        $editorial->createTranslation('page-welcome', 'en', 'welcome');
        $editorial->publishLocalized('page-welcome', 'en');
        $this->status = new PagePublicStatus($db);
        $this->app = AppFactory::create(dirname(__DIR__), $this->databasePath);
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        unlink($this->databasePath);
    }

    public function test_existing_pages_stay_published_without_a_notice(): void
    {
        // The migration must not change what readers see on pages that already exist.
        // A migração não pode alterar o que o leitor vê nas páginas que já existem.
        self::assertSame('published', $this->status->of('page-welcome'));
        self::assertStringNotContainsString('class="notice public-status', $this->body(self::PT));
    }

    public function test_review_and_soon_show_a_localized_notice_on_every_edition(): void
    {
        // One setting applies to all editions, and each edition explains it in its own language.
        // Uma única opção vale para todas as edições, e cada edição a explica no próprio idioma.
        $this->status->set('page-welcome', 'review');
        self::assertStringContainsString('<strong>Em revisão.</strong>', $this->body(self::PT));
        self::assertStringContainsString('<strong>Under review.</strong>', $this->body(self::EN));

        $this->status->set('page-welcome', 'soon');
        self::assertStringContainsString('<strong>Em breve.</strong>', $this->body(self::PT));
        self::assertStringContainsString('<strong>Coming soon.</strong>', $this->body(self::EN));

        // Returning to "published" removes the notice; the revision kept being served throughout.
        // Voltar para "published" remove o aviso; a revisão continuou sendo servida o tempo todo.
        $this->status->set('page-welcome', 'published');
        self::assertStringNotContainsString('class="notice public-status', $this->body(self::PT));
    }

    public function test_invalid_status_is_rejected_by_the_service(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->status->set('page-welcome', 'draft');
    }

    public function test_only_editors_with_a_valid_token_can_change_the_status(): void
    {
        $path = '/admin/pages/page-welcome/public-status';
        // Anonymous readers and requests without the CSRF token are refused before any write.
        // Leitores anônimos e requisições sem token CSRF são recusados antes de qualquer gravação.
        self::assertSame(403, $this->app->handle($this->request('POST', $path)->withParsedBody(['public_status' => 'review']))->getStatusCode());
        $_SESSION = ['user' => ['role' => 'editor']];
        self::assertSame(403, $this->app->handle($this->request('POST', $path)->withParsedBody(['public_status' => 'review']))->getStatusCode());
        self::assertSame('published', $this->status->of('page-welcome'));

        $token = CsrfToken::current();
        self::assertSame(422, $this->app->handle($this->request('POST', $path)->withParsedBody(['csrf' => $token, 'public_status' => 'draft']))->getStatusCode());
        // A repeated submission is idempotent and lands on the release screen's status section.
        // Um envio repetido é idempotente e volta para a seção de situação da tela de publicação.
        foreach (['review', 'review'] as $choice) {
            $response = $this->app->handle($this->request('POST', $path)->withParsedBody(['csrf' => $token, 'public_status' => $choice]));
            self::assertSame(303, $response->getStatusCode());
            self::assertStringEndsWith('#situacao', $response->getHeaderLine('Location'));
        }
        self::assertSame('review', $this->status->of('page-welcome'));
        self::assertStringContainsString('<option value="review" selected>', (string) $this->app->handle($this->request('GET', '/admin/pages/page-welcome/release'))->getBody());
        self::assertSame(404, $this->app->handle($this->request('POST', '/admin/pages/missing/public-status')->withParsedBody(['csrf' => $token, 'public_status' => 'review']))->getStatusCode());
    }

    public function test_content_package_round_trips_the_status(): void
    {
        $this->status->set('page-welcome', 'soon');
        $package = (new ContentPackageService(Database::connect($this->databasePath)))->exportPublishedPage('page-welcome');
        self::assertNotNull($package);

        // Import into a fresh installation that has never seen the page.
        // Importa em uma instalação nova que nunca recebeu a página.
        $targetPath = tempnam(sys_get_temp_dir(), 'usinadocs-status-target-');
        try {
            $target = Database::connect($targetPath);
            Schema::migrate($target, dirname(__DIR__));
            $target->exec("INSERT INTO sites (id, slug, name) VALUES ('site-target', 'target', 'Target')");
            $target->exec("INSERT INTO languages (code, name, native_name) VALUES ('pt', 'Portuguese', 'Português'), ('en', 'English', 'English'), ('es', 'Spanish', 'Español')");
            $result = (new ContentPackageService($target))->import($package['content']);
            self::assertTrue($result['imported'], implode('; ', $result['errors']));
            self::assertSame('soon', (new PagePublicStatus($target))->of('page-welcome'));
        } finally {
            unlink($targetPath);
        }

        // The status travels in page.json, the documented place for page-level metadata.
        // A situação viaja em page.json, o local documentado para metadados da página.
        $zip = new \ZipArchive();
        $file = tempnam(sys_get_temp_dir(), 'usinadocs-status-zip-');
        file_put_contents($file, $package['content']);
        $zip->open($file);
        $pageJson = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (str_ends_with((string) $zip->getNameIndex($i), '/page.json')) {
                $pageJson = (string) $zip->getNameIndex($i);
            }
        }
        self::assertNotNull($pageJson);
        $page = json_decode((string) $zip->getFromName($pageJson), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('soon', $page['public_status']);
        $zip->close();
        unlink($file);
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
