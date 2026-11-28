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
use UsinaDocs\Core\Content\PageEvidence;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Core\Security\CsrfToken;

/**
 * Protects the evidence contract: validated sources and checks, private by default, an optional
 * per-content-type requirement that keeps new incomplete pages "under review", and package transfer.
 *
 * Protege o contrato da evidência: fontes e verificações validadas, privadas por padrão, uma exigência
 * opcional por tipo de conteúdo que mantém páginas novas incompletas "em revisão" e a transferência por pacote.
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

    public function test_required_evidence_applies_only_to_pages_created_after_the_rule(): void
    {
        $_SESSION = ['user' => ['role' => 'editor']];
        $token = CsrfToken::current();
        $db = Database::connect($this->databasePath);
        $model = (string) $db->query("SELECT id FROM editorial_models WHERE content_type = 'article'")->fetchColumn();
        self::assertNotSame('', $model);
        // Backdate the seed page so it clearly predates the rule, whatever the clock resolution.
        // Retroage a página semeada para que ela anteceda a regra com clareza, qualquer que seja a resolução do relógio.
        $db->exec("UPDATE pages SET created_at = '2026-01-01T00:00:00+00:00' WHERE id = 'page-welcome'");
        $toggle = $this->app->handle($this->request('POST', '/admin/models/'.$model.'/evidence-requirement')->withParsedBody(['csrf' => $token, 'required' => '1']));
        self::assertSame(303, $toggle->getStatusCode());
        self::assertTrue($this->evidence->isRequired('article'));

        // The decision of 2026-11-28: pages that existed before the rule keep "published" without evidence.
        // Decisão de 28/11/2026: páginas que já existiam antes da regra continuam "publicadas" sem evidência.
        self::assertFalse($this->evidence->requiresFor('page-welcome'));
        self::assertStringNotContainsString('class="notice public-status', $this->body('/pt/p/bem-vindo'));
        $status = '/admin/pages/page-welcome/public-status';
        self::assertSame(303, $this->app->handle($this->request('POST', $status)->withParsedBody(['csrf' => $token, 'public_status' => 'published']))->getStatusCode());

        // A page created after the rule shows "under review" and cannot be set to published until the record is complete.
        // Uma página criada depois da regra mostra "em revisão" e não pode ser publicada até o registro ficar completo.
        $editorial = new EditorialService($db);
        $new = $editorial->create('Novo artigo', 'novo-artigo', 'Resumo', 'Texto', '', '', 'article');
        $editorial->publish($new);
        self::assertTrue($this->evidence->requiresFor($new));
        self::assertStringContainsString('<strong>Em revisão.</strong>', $this->body('/pt/p/novo-artigo'));
        $newStatus = '/admin/pages/'.$new.'/public-status';
        self::assertSame(422, $this->app->handle($this->request('POST', $newStatus)->withParsedBody(['csrf' => $token, 'public_status' => 'published']))->getStatusCode());

        // Saving through the editor form parses one entry per line and restores "published" for readers.
        // Salvar pelo formulário do editor interpreta uma entrada por linha e restaura "publicada" para o leitor.
        $saved = $this->app->handle($this->request('POST', '/admin/pages/'.$new.'/evidence')->withParsedBody([
            'csrf' => $token,
            'sources' => "Manual oficial | https://example.test/manual | 2026-11-28 | versão 12\n",
            'checks' => 'read | Assinatura conferida | passed',
            'pending' => '',
        ]));
        self::assertSame(303, $saved->getStatusCode());
        self::assertStringEndsWith('#evidencia', $saved->getHeaderLine('Location'));
        self::assertFalse($this->evidence->of($new)['public']);
        self::assertSame(303, $this->app->handle($this->request('POST', $newStatus)->withParsedBody(['csrf' => $token, 'public_status' => 'published']))->getStatusCode());
        self::assertStringNotContainsString('class="notice public-status', $this->body('/pt/p/novo-artigo'));

        // Switching the rule off and on starts a new period, so the page created before it is no longer covered.
        // Desligar e religar a regra começa um novo período, então a página criada antes dele deixa de estar sujeita.
        $this->evidence->setRequired('article', false);
        $db->exec("UPDATE pages SET created_at = '2026-02-01T00:00:00+00:00' WHERE id = '".$new."'");
        $this->evidence->setRequired('article', true);
        self::assertFalse($this->evidence->requiresFor($new));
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
