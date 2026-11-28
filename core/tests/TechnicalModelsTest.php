<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\ContentPackageService;
use UsinaDocs\Core\Content\EditorialService;
use UsinaDocs\Core\Content\TechnicalBlocks;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;

/**
 * Protects the technical models (P5): real AdvPL Guide pages of each type (function, class, entry point)
 * are rebuilt from their visible fields, methods are collapsible with stable anchors, empty blocks are hidden,
 * blank required artifacts block publication and the new type travels in content packages.
 *
 * Protege os modelos técnicos (P5): páginas reais do AdvPL Guia de cada tipo (função, classe, ponto de entrada)
 * são recriadas a partir dos campos visíveis, métodos são recolhíveis com âncoras estáveis, blocos vazios ficam ocultos,
 * artefatos obrigatórios em branco bloqueiam a publicação e o novo tipo viaja nos pacotes de conteúdo.
 */
final class TechnicalModelsTest extends TestCase
{
    private string $databasePath;
    private App $app;
    private EditorialService $editorial;

    protected function setUp(): void
    {
        $this->databasePath = tempnam(sys_get_temp_dir(), 'usinadocs-technical-');
        $db = Database::connect($this->databasePath);
        Schema::migrate($db, dirname(__DIR__));
        Schema::seed($db);
        $this->editorial = new EditorialService($db);
        $this->app = AppFactory::create(dirname(__DIR__), $this->databasePath);
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        unlink($this->databasePath);
    }

    public function test_seed_offers_the_technical_models_with_their_essential_artifacts(): void
    {
        $models = array_column($this->editorial->editorialModels(), null, 'content_type');
        self::assertArrayHasKey('function', $models);
        $required = static fn (string $type): array => array_column(array_filter($models[$type]['artifacts'], static fn (array $artifact): bool => $artifact['required']), 'type');
        self::assertSame(['signature', 'text', 'reference'], $required('function'));
        self::assertSame(['signature', 'text', 'method', 'reference'], $required('class'));
        self::assertSame(['signature', 'text', 'reference'], $required('entry_point'));
        self::assertContains('related', array_column($models['article']['artifacts'], 'type'));
    }

    public function test_function_page_from_the_advpl_guide_keeps_every_visible_field(): void
    {
        // AllTrim, as published by the AdvPL Guide: signature, return, parameter, example with result, notes, practices, related pages and sources.
        // AllTrim, como publicada pelo AdvPL Guia: assinatura, retorno, parâmetro, exemplo com resultado, observações, práticas, relacionados e fontes.
        $page = $this->publish('AllTrim', 'alltrim', 'function', [
            ['type' => 'signature', 'data' => ['language' => 'advpl', 'signature' => 'AllTrim(xValue) -> cTrimmed', 'returns' => 'Caractere.']],
            ['type' => 'text', 'data' => ['body' => 'AllTrim remove os espaços à esquerda e à direita de um texto.']],
            ['type' => 'parameters', 'data' => ['items' => [['name' => 'xValue', 'type' => 'Variável', 'required' => true, 'description' => 'Texto; outro tipo retorna vazio conforme TDN.']]]],
            ['type' => 'code', 'data' => ['language' => 'advpl', 'caption' => 'Exemplo comentado', 'code' => 'cSaida := AllTrim(cEntrada)', 'result' => 'Exibe [AB  CD].']],
            ['type' => 'list', 'data' => ['style' => 'notes', 'items' => ['Não recorte componentes de chave com largura fixa.']]],
            ['type' => 'list', 'data' => ['style' => 'practices', 'items' => "Valide o tipo antes.\n\n  "]],
            ['type' => 'related', 'data' => ['items' => [['title' => 'ValType', 'url' => '/pt/p/valtype', 'kind' => 'Função'], ['title' => 'Ataque', 'url' => 'javascript:alert(1)']]]],
            ['type' => 'reference', 'data' => ['title' => 'TOTVS. AllTrim', 'url' => 'https://tdn.totvs.com/display/tec/AllTrim']],
        ]);
        $body = $this->body('/pt/p/alltrim');
        self::assertStringContainsString('<div class="type">Função ou comando</div>', $body);
        self::assertStringContainsString('<h2>Sintaxe</h2>', $body);
        self::assertStringContainsString('<pre class="signature"><code>AllTrim(xValue) -&gt; cTrimmed</code></pre>', $body);
        self::assertStringContainsString('<strong>Retorno:</strong> Caractere.', $body);
        // "Required" is written as text in its own column, never shown only by color.
        // "Obrigatório" é escrito em texto na própria coluna, nunca indicado só por cor.
        self::assertStringContainsString('<th scope="row"><code>xValue</code></th><td>Variável</td><td>Sim</td>', $body);
        self::assertStringContainsString('<pre class="code-result">Exibe [AB  CD].</pre>', $body);
        self::assertStringContainsString('<h2>Observações</h2>', $body);
        self::assertStringContainsString('<h2>Boas práticas</h2>', $body);
        self::assertStringContainsString('<li>Valide o tipo antes.</li>', $body);
        self::assertStringContainsString('<a href="/pt/p/valtype">ValType</a> <span class="related-kind">(Função)</span>', $body);
        // Unsafe links are dropped, like in the bibliography.
        // Links inseguros são descartados, como na bibliografia.
        self::assertStringNotContainsString('javascript:', $body);
        self::assertStringContainsString('TOTVS. AllTrim', $body);
    }

    public function test_class_methods_are_collapsible_with_stable_unique_anchors(): void
    {
        $method = static fn (string $name, string $signature, string $description): array => ['type' => 'method', 'data' => ['name' => $name, 'signature' => $signature, 'description' => $description, 'language' => 'advpl']];
        $this->publish('FWBreadCrumb', 'fwbreadcrumb', 'class', [
            ['type' => 'signature', 'data' => ['signature' => 'FWBreadCrumb():New(oOwner, [lForce])']],
            ['type' => 'text', 'data' => ['body' => 'A classe constrói uma trilha de rotinas dentro de um container.']],
            ['type' => 'parameters', 'data' => ['title' => 'Parâmetros do construtor', 'items' => "oOwner | Objeto | sim | Container de interface já preparado.\nlForce | Lógico | não | Força atualização do caminho."]],
            $method('New', 'FWBreadCrumb():New(oOwner, [lForce])', 'Recebe o container da trilha.'),
            $method('Activate / Deactivate', 'o:Activate() / o:Deactivate()', 'Cria componentes visuais e depois os desativa.'),
            $method('New', 'o:New()', 'Sobrecarga hipotética para testar âncoras repetidas.'),
            ['type' => 'reference', 'data' => ['title' => 'TOTVS. FWBreadCrumb', 'url' => 'https://tdn.totvs.com/display/framework/FWBreadCrumb']],
        ]);
        $body = $this->body('/pt/p/fwbreadcrumb');
        self::assertStringContainsString('<h2>Parâmetros do construtor</h2>', $body);
        self::assertStringContainsString('<td>Lógico</td><td>Não</td>', $body);
        // Collapsed by default (no "open" attribute), with anchors that do not depend on the edition's language.
        // Recolhidos por padrão (sem atributo "open"), com âncoras que não dependem do idioma da edição.
        self::assertStringContainsString('<details class="method" id="method-new">', $body);
        self::assertStringContainsString('<details class="method" id="method-activate-deactivate">', $body);
        self::assertStringContainsString('<details class="method" id="method-new-2">', $body);
        self::assertStringContainsString('<summary><code>Activate / Deactivate</code></summary>', $body);
        self::assertStringContainsString("addEventListener('hashchange',openMethodFromHash)", $body);
    }

    public function test_entry_point_page_and_english_labels(): void
    {
        $page = $this->publish('F040FAB', 'pe-f040fab', 'entry_point', [
            ['type' => 'signature', 'data' => ['language' => 'advpl', 'signature' => 'ExecBlock("F040FAB", .F., .F., nSavRec)', 'returns' => 'Contrato específico não confirmado nas fontes públicas.']],
            ['type' => 'text', 'data' => ['body' => 'Complementa a gravação do título de FABOV gerado no contas a receber.']],
            ['type' => 'parameters', 'data' => ['title' => 'Parâmetros e contexto', 'items' => [['name' => 'PARAMIXB', 'type' => 'Contextual', 'required' => false, 'description' => 'Contexto do quarto argumento de ExecBlock.']]]],
            ['type' => 'list', 'data' => ['style' => 'pitfalls', 'items' => ['Não presumir que PARAMIXB seja array.']]],
            ['type' => 'reference', 'data' => ['title' => 'TOTVS. Pontos de Entrada', 'url' => 'https://tdn.totvs.com/display/PROT/Pontos+de+Entrada']],
        ]);
        $body = $this->body('/pt/p/pe-f040fab');
        self::assertStringContainsString('<span class="tok-string">&quot;F040FAB&quot;</span>', $body);
        self::assertStringContainsString('<th scope="row"><code>PARAMIXB</code></th><td>Contextual</td><td>Não</td>', $body);
        self::assertStringContainsString('<h2>Armadilhas</h2>', $body);

        // Each edition keeps its own blocks; the block labels follow the edition's language.
        // Cada edição mantém seus próprios blocos; os rótulos dos blocos seguem o idioma da edição.
        $this->editorial->createTranslation($page, 'en', 'pe-f040fab');
        $this->editorial->replaceDraftBlocks($page, 'en', [
            ['type' => 'signature', 'data' => ['signature' => 'ExecBlock("F040FAB", .F., .F., nSavRec)', 'returns' => 'Not confirmed.']],
            ['type' => 'parameters', 'data' => ['items' => [['name' => 'PARAMIXB', 'type' => 'Contextual', 'required' => 'no', 'description' => 'Context.']]]],
            ['type' => 'list', 'data' => ['style' => 'pitfalls', 'items' => ['Do not assume PARAMIXB is an array.']]],
        ]);
        $this->editorial->publishLocalized($page, 'en');
        $english = $this->body('/en/p/pe-f040fab');
        self::assertStringContainsString('<h2>Syntax</h2>', $english);
        self::assertStringContainsString('<strong>Returns:</strong> Not confirmed.', $english);
        self::assertStringContainsString('<th scope="col">Required</th>', $english);
        self::assertStringContainsString('<td>Contextual</td><td>No</td>', $english);
        self::assertStringContainsString('<h2>Pitfalls</h2>', $english);
    }

    public function test_empty_blocks_are_hidden_and_blank_required_artifacts_block_publication(): void
    {
        $page = $this->editorial->create('Rascunho técnico', 'rascunho-tecnico', '', 'Descrição', '', '', 'function');
        $this->editorial->replaceDraftBlocks($page, 'pt', [
            ['type' => 'signature', 'data' => ['signature' => '   ', 'returns' => 'Nada']],
            ['type' => 'text', 'data' => ['body' => 'Descrição']],
            ['type' => 'parameters', 'data' => ['items' => "| sem nome | sim |\n"]],
            ['type' => 'list', 'data' => ['style' => 'notes', 'items' => []]],
            ['type' => 'related', 'data' => ['items' => [['title' => 'Sem link', 'url' => '//example.test']]]],
            ['type' => 'reference', 'data' => ['title' => 'Fonte']],
        ]);
        // A signature with only spaces does not count as the required "syntax" artifact.
        // Uma assinatura só com espaços não conta como o artefato obrigatório de sintaxe.
        self::assertSame(['Sintaxe e retorno'], $this->editorial->missingRequiredArtifacts($page));

        $this->editorial->publish($page);
        $body = $this->body('/pt/p/rascunho-tecnico');
        foreach (['<h2>Sintaxe</h2>', '<h2>Parâmetros</h2>', '<h2>Observações</h2>', '<h2>Páginas relacionadas</h2>', 'sem nome', '//example.test'] as $hidden) {
            self::assertStringNotContainsString($hidden, $body);
        }
        self::assertTrue(TechnicalBlocks::isEmpty('method', ['name' => ' ', 'description' => 'Sem nome']));
        self::assertFalse(TechnicalBlocks::isEmpty('method', ['name' => 'New']));
    }

    public function test_existing_installations_keep_their_published_model_history(): void
    {
        // Simulate an installation seeded before P5: its class model has no method artifact.
        // Simula uma instalação semeada antes da P5: seu modelo de classe não tem o artefato de método.
        $db = Database::connect($this->databasePath);
        $db->exec("DELETE FROM editorial_model_artifacts WHERE model_id = 'model-class' AND artifact_type = 'method'");
        $db->exec("DELETE FROM editorial_model_revision_artifacts WHERE model_revision_id = 'model-revision-class-1' AND artifact_type = 'method'");
        Schema::seed($db);
        self::assertSame(0, (int) $db->query("SELECT COUNT(*) FROM editorial_model_artifacts WHERE model_id = 'model-class' AND artifact_type = 'method'")->fetchColumn());
        self::assertSame(0, (int) $db->query("SELECT COUNT(*) FROM editorial_model_revision_artifacts WHERE model_revision_id = 'model-revision-class-1' AND artifact_type = 'method'")->fetchColumn());
    }

    public function test_migration_widens_the_content_type_constraint_of_older_installations(): void
    {
        // Recreate the constraint written before P5, with a page already classified.
        // Recria a restrição gravada antes da P5, com uma página já classificada.
        $db = Database::connect($this->databasePath);
        $db->exec('PRAGMA foreign_keys = OFF');
        $db->exec('DROP TABLE page_metadata');
        $db->exec("CREATE TABLE page_metadata (page_id TEXT PRIMARY KEY REFERENCES pages(id), content_type TEXT NOT NULL DEFAULT 'reference' CHECK (content_type IN ('reference', 'article', 'lesson', 'class', 'entry_point')), updated_at TEXT NOT NULL)");
        $db->exec("INSERT INTO page_metadata VALUES ('page-welcome', 'article', '2026-01-01T00:00:00+00:00')");
        $db->exec('PRAGMA foreign_keys = ON');

        Schema::migrate($db, dirname(__DIR__));
        Schema::migrate($db, dirname(__DIR__));
        self::assertSame('article', $db->query("SELECT content_type FROM page_metadata WHERE page_id = 'page-welcome'")->fetchColumn());
        self::assertSame([], $db->query('PRAGMA foreign_key_check')->fetchAll());
        $page = $this->editorial->create('Nova função', 'nova-funcao', '', 'Texto', '', '', 'function');
        self::assertSame('function', $db->query('SELECT content_type FROM page_metadata WHERE page_id = '.$db->quote($page))->fetchColumn());
        // Unknown types are still refused by the database.
        // Tipos desconhecidos continuam recusados pelo banco.
        $this->expectException(\PDOException::class);
        $db->exec("UPDATE page_metadata SET content_type = 'unknown' WHERE page_id = 'page-welcome'");
    }

    public function test_content_package_round_trips_the_function_type_and_technical_blocks(): void
    {
        $page = $this->publish('AllTrim', 'alltrim', 'function', [
            ['type' => 'signature', 'data' => ['signature' => 'AllTrim(xValue) -> cTrimmed']],
            ['type' => 'text', 'data' => ['body' => 'Remove espaços.']],
            ['type' => 'method', 'data' => ['name' => 'New']],
            ['type' => 'reference', 'data' => ['title' => 'TOTVS']],
        ]);
        $package = (new ContentPackageService(Database::connect($this->databasePath)))->exportPublishedPage($page);
        self::assertNotNull($package);

        $targetPath = tempnam(sys_get_temp_dir(), 'usinadocs-technical-target-');
        try {
            $target = Database::connect($targetPath);
            Schema::migrate($target, dirname(__DIR__));
            $target->exec("INSERT INTO sites (id, slug, name) VALUES ('site-target', 'target', 'Target')");
            $target->exec("INSERT INTO languages (code, name, native_name) VALUES ('pt', 'Portuguese', 'Português'), ('en', 'English', 'English'), ('es', 'Spanish', 'Español')");
            $result = (new ContentPackageService($target))->import($package['content']);
            self::assertTrue($result['imported'], implode('; ', $result['errors']));
            self::assertSame('function', $target->query("SELECT content_type FROM page_metadata WHERE page_id = ".$target->quote($page))->fetchColumn());
            $types = $target->query("SELECT b.type FROM page_localizations l JOIN blocks b ON b.page_revision_id = l.published_revision_id WHERE l.page_id = ".$target->quote($page)." ORDER BY b.position")->fetchAll(\PDO::FETCH_COLUMN);
            self::assertSame(['signature', 'text', 'method', 'reference'], $types);
        } finally {
            unlink($targetPath);
        }
    }

    private function publish(string $title, string $slug, string $type, array $blocks): string
    {
        $page = $this->editorial->create($title, $slug, 'Resumo', '', '', '', $type);
        $this->editorial->replaceDraftBlocks($page, 'pt', $blocks);
        // Every rebuilt page fills the model's required artifacts, so the editor would let it be published.
        // Toda página recriada preenche os artefatos obrigatórios do modelo, então o editor permitiria publicá-la.
        self::assertSame([], $this->editorial->missingRequiredArtifacts($page));
        $this->editorial->publish($page);

        return $page;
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
