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
use UsinaDocs\Core\Content\PageEvidence;
use UsinaDocs\Core\Content\PagePublicStatus;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Core\Security\CsrfToken;

/**
 * Protects the evidence contract: validated sources and checks, private by default, an optional
 * per-content-type requirement that keeps incomplete pages "under review", and package transfer.
 *
 * Protege o contrato da evidência: fontes e verificações validadas, privadas por padrão, uma exigência
 * opcional por tipo de conteúdo que mantém páginas incompletas "em revisão" e a transferência por pacote.
 */
final class PageEvidenceTest extends TestCase
{
    private const RECORD = [
        'sources' => [['title' => 'Manual oficial', 'url' => 'https://example.test/manual', 'consulted_at' => '2026-11-28', 'scope' => 'versão 12']],
        'checks' => [['kind' => 'read', 'description' => 'Assinatura conferida no manual', 'result' => 'passed'], ['kind' => 'executed', 'description' => 'Exemplo executado', 'result' => 'partial']],
        'pending' => 'Executar no release seguinte.',
        'public' => true,
    ];

    private string $databasePath;
    private App $app;
    private PageEvidence $evidence;

    protected function setUp(): void
    {
        $this->databasePath = tempnam(sys_get_temp_dir(), 'usinadocs-evidence-');
        $db = Database::connect($this->databasePath);
        Schema::migrate($db, dirname(__DIR__));
        Schema::seed($db);
        $this->evidence = new PageEvidence($db);
        $this->app = AppFactory::create(dirname(__DIR__), $this->databasePath);
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        unlink($this->databasePath);
    }

    public function test_public_evidence_keeps_reading_and_execution_apart_and_private_evidence_stays_hidden(): void
    {
        $this->evidence->save('page-welcome', self::RECORD);
        $body = $this->body('/pt/p/bem-vindo');
        self::assertStringContainsString('<summary>Evidência e verificação</summary>', $body);
        self::assertStringContainsString('<strong>Leitura</strong> (confirmado): Assinatura conferida no manual', $body);
        self::assertStringContainsString('<strong>Execução</strong> (parcial): Exemplo executado', $body);
        self::assertStringContainsString('Executar no release seguinte.', $body);

        // Editors may keep evidence as an internal note; nothing reaches the reader then.
        // Editores podem manter a evidência como nota interna; nesse caso nada chega ao leitor.
        $this->evidence->save('page-welcome', ['public' => false] + self::RECORD);
        self::assertStringNotContainsString('page-evidence"', $this->body('/pt/p/bem-vindo'));
    }

    public function test_invalid_entries_are_rejected(): void
    {
        foreach ([
            ['sources' => [['title' => '']]],
            ['sources' => [['title' => 'Fonte', 'url' => 'javascript:alert(1)']]],
            ['sources' => [['title' => 'Fonte', 'consulted_at' => '28/11/2026']]],
            ['checks' => [['kind' => 'tested', 'description' => 'x', 'result' => 'passed']]],
            ['checks' => [['kind' => 'read', 'description' => '', 'result' => 'passed']]],
        ] as $invalid) {
            try {
                PageEvidence::normalize($invalid);
                self::fail('Invalid evidence accepted: '.json_encode($invalid));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function test_required_evidence_keeps_incomplete_pages_under_review(): void
    {
        $_SESSION = ['user' => ['role' => 'editor']];
        $token = CsrfToken::current();
        // The article model is the seed page's type. Requiring evidence shows "under review" until it is complete.
        // O modelo de artigo é o tipo da página semeada. Exigir evidência mostra "em revisão" até ela ficar completa.
        $model = (string) Database::connect($this->databasePath)->query("SELECT id FROM editorial_models WHERE content_type = 'article'")->fetchColumn();
        self::assertNotSame('', $model);
        $toggle = $this->app->handle($this->request('POST', '/admin/models/'.$model.'/evidence-requirement')->withParsedBody(['csrf' => $token, 'required' => '1']));
        self::assertSame(303, $toggle->getStatusCode());
        self::assertTrue($this->evidence->isRequired('article'));
        self::assertStringContainsString('<strong>Em revisão.</strong>', $this->body('/pt/p/bem-vindo'));

        $status = '/admin/pages/page-welcome/public-status';
        self::assertSame(422, $this->app->handle($this->request('POST', $status)->withParsedBody(['csrf' => $token, 'public_status' => 'published']))->getStatusCode());

        // Saving through the editor form parses one entry per line and restores "published" for readers.
        // Salvar pelo formulário do editor interpreta uma entrada por linha e restaura "publicada" para o leitor.
        $saved = $this->app->handle($this->request('POST', '/admin/pages/page-welcome/evidence')->withParsedBody([
            'csrf' => $token,
            'sources' => "Manual oficial | https://example.test/manual | 2026-11-28 | versão 12\n",
            'checks' => 'read | Assinatura conferida | passed',
            'pending' => '',
        ]));
        self::assertSame(303, $saved->getStatusCode());
        self::assertStringEndsWith('#evidencia', $saved->getHeaderLine('Location'));
        self::assertFalse($this->evidence->of('page-welcome')['public']);
        self::assertSame(303, $this->app->handle($this->request('POST', $status)->withParsedBody(['csrf' => $token, 'public_status' => 'published']))->getStatusCode());
        self::assertStringNotContainsString('class="notice public-status', $this->body('/pt/p/bem-vindo'));
        self::assertSame(PagePublicStatus::PUBLISHED, (new PagePublicStatus(Database::connect($this->databasePath)))->of('page-welcome'));
    }

    public function test_editor_routes_require_a_session_and_keep_typed_text_after_an_error(): void
    {
        self::assertSame(403, $this->app->handle($this->request('POST', '/admin/pages/page-welcome/evidence')->withParsedBody(['sources' => 'x']))->getStatusCode());
        $_SESSION = ['user' => ['role' => 'editor']];
        $response = $this->app->handle($this->request('POST', '/admin/pages/page-welcome/evidence')->withParsedBody([
            'csrf' => CsrfToken::current(), 'sources' => 'Fonte sem link válido | ftp://example.test', 'checks' => '',
        ]));
        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('Fonte sem link válido | ftp://example.test</textarea>', (string) $response->getBody());
        self::assertNull($this->evidence->of('page-welcome'));
    }

    public function test_content_package_round_trips_the_evidence(): void
    {
        $this->evidence->save('page-welcome', self::RECORD);
        $package = (new ContentPackageService(Database::connect($this->databasePath)))->exportPublishedPage('page-welcome');
        self::assertNotNull($package);

        $targetPath = tempnam(sys_get_temp_dir(), 'usinadocs-evidence-target-');
        try {
            $target = Database::connect($targetPath);
            Schema::migrate($target, dirname(__DIR__));
            $target->exec("INSERT INTO sites (id, slug, name) VALUES ('site-target', 'target', 'Target')");
            $target->exec("INSERT INTO languages (code, name, native_name) VALUES ('pt', 'Portuguese', 'Português'), ('en', 'English', 'English'), ('es', 'Spanish', 'Español')");
            $result = (new ContentPackageService($target))->import($package['content']);
            self::assertTrue($result['imported'], implode('; ', $result['errors']));
            $imported = (new PageEvidence($target))->of('page-welcome');
            self::assertNotNull($imported);
            unset($imported['updated_at']);
            self::assertSame(PageEvidence::normalize(self::RECORD), $imported);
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
