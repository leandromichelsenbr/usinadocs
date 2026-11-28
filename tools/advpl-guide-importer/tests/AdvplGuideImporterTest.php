<?php

declare(strict_types=1);

namespace UsinaDocs\Tools\AdvplGuide\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\ContentPackageService;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Tools\AdvplGuide\Importer;
use UsinaDocs\Tools\AdvplGuide\Verifier;

foreach (['BundleReader', 'PageMapper', 'PackageWriter', 'Importer', 'Verifier'] as $class) {
    require_once dirname(__DIR__).'/src/'.$class.'.php';
}

/**
 * Protects the AdvPL Guide importer (P7): it reads the bundles like the guide's router, maps real fields to the
 * P5 technical blocks, writes packages the core imports without errors, keeps every new address and internal
 * link working, reports what it leaves out and produces the same package on every run.
 *
 * Protege o importador do AdvPL Guia (P7): ele lê os bundles como o roteador do guia, converte campos reais nos
 * blocos técnicos da P5, grava pacotes que o núcleo importa sem erros, mantém funcionando cada endereço novo e
 * link interno, relata o que deixa de fora e produz o mesmo pacote em toda execução.
 */
final class AdvplGuideImporterTest extends TestCase
{
    private const SITE = __DIR__.'/fixtures/site';
    private const CREATED = '2026-11-28T00:00:00Z';

    private string $out;

    protected function setUp(): void
    {
        $this->out = sys_get_temp_dir().'/advpl-guide-importer-'.bin2hex(random_bytes(6));
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        foreach (glob($this->out.'/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->out)) {
            rmdir($this->out);
        }
        $_SESSION = [];
    }

    public function test_reader_follows_the_guide_router_and_the_report_explains_every_omission(): void
    {
        $summary = Importer::run(self::SITE, $this->out, [], 200, '', self::CREATED)['summary'];
        // dbseek, alltrim, fwbreadcrumb, the later "duplicado" and the pe-f040fab supplement; the collection waits for P10.
        // dbseek, alltrim, fwbreadcrumb, o "duplicado" posterior e o suplemento pe-f040fab; a coleção aguarda a P10.
        self::assertSame(6, $summary['entries']);
        self::assertSame(5, $summary['imported']);
        self::assertSame(7, $summary['editions']);
        self::assertSame(['class' => 1, 'entry_point' => 1, 'function' => 3], $summary['content_types']);
        self::assertContains('duplicate slug "duplicado": the later catalog entry is used, as on the public site', $summary['warnings']);
        self::assertSame(1, $summary['media_to_migrate']);

        $report = json_decode((string) file_get_contents($this->out.'/report.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([['slug' => 'indice-pontos-de-entrada', 'reason' => 'collections (indexes) are planned for P10']], $report['skipped']);
        self::assertSame([['source' => '/assets/examples/alltrim.png', 'page_id' => 'advpl-alltrim']], $report['media']);
        $alltrim = array_values(array_filter($report['pages'], static fn (array $page): bool => $page['slug'] === 'alltrim'))[0];
        self::assertSame('unknown field, not imported', $alltrim['discarded']['mystery']);
        self::assertArrayHasKey('seo_title', $alltrim['discarded']);
        self::assertContains('https://advpl.usinabr.com.br/pt/topic/valtype/', $alltrim['external_links']);
        // Every fixture page fills its model's required artifacts, so none is flagged for editors.
        // Toda página da fixture preenche os artefatos obrigatórios do modelo, então nenhuma é sinalizada.
        self::assertSame(0, $summary['pages_missing_required_artifacts']);
        // The fixes file ran on the catalog, as on the public site.
        // O arquivo de correções foi aplicado ao catálogo, como no site público.
        self::assertStringContainsString('Pesquisa uma chave no índice ativo.', $this->revision('advpl-dbseek', 'pt-BR'));
    }

    public function test_packages_import_into_the_core_and_every_address_answers(): void
    {
        Importer::run(self::SITE, $this->out, [], 2, '', self::CREATED);
        self::assertCount(3, glob($this->out.'/advpl-guide-*.zip'));
        $result = Verifier::run(dirname(__DIR__, 3).'/core', $this->out);
        self::assertSame([], $result['errors']);
        self::assertSame([], $result['broken']);
        self::assertSame(5, $result['imported']);

        $csv = (string) file_get_contents($this->out.'/url-inventory.csv');
        self::assertStringContainsString('pt,https://advpl.usinabr.com.br/pt/topic/alltrim/,/pt/p/alltrim,advpl-alltrim,function,review', $csv);
        $redirects = (string) file_get_contents($this->out.'/redirects.htaccess');
        self::assertStringContainsString('RewriteRule ^pt/topic/pe\-f040fab/?$ /pt/p/pe-f040fab [R=301,L]', $redirects);
    }

    public function test_imported_pages_keep_the_visible_fields_of_each_type(): void
    {
        Importer::run(self::SITE, $this->out, [], 200, '', self::CREATED);
        $database = tempnam(sys_get_temp_dir(), 'advpl-guide-render-');
        try {
            $db = Database::connect($database);
            $core = dirname(__DIR__, 3).'/core';
            Schema::migrate($db, $core);
            Schema::seed($db);
            $result = (new ContentPackageService($db))->import((string) file_get_contents($this->out.'/advpl-guide-001.zip'));
            self::assertTrue($result['imported'], implode('; ', $result['errors']));
            $app = AppFactory::create($core, $database);
            $get = static fn (string $path): string => (string) $app->handle((new ServerRequestFactory())->createServerRequest('GET', $path))->getBody();

            $pt = $get('/pt/p/alltrim');
            self::assertStringContainsString('<div class="type">Função ou comando</div>', $pt);
            self::assertStringContainsString('AllTrim(xValue) -&gt; cTrimmed', $pt);
            self::assertStringContainsString('<strong>Retorno:</strong> Caractere.', $pt);
            // The guide's "default" column stays visible inside the description.
            // A coluna "padrão" do guia continua visível dentro da descrição.
            self::assertStringContainsString('<td>Texto. (Padrão: &quot;&quot;)</td>', $pt);
            self::assertStringContainsString('<pre class="code-result">Exibe [AB  CD].</pre>', $pt);
            // Identical notes and practices are shown once, like on the guide.
            // Observações e práticas idênticas aparecem uma vez, como no guia.
            self::assertSame(1, substr_count($pt, 'Não recorte chaves de largura fixa.'));
            self::assertStringContainsString('<strong>Em revisão.</strong>', $pt);
            self::assertStringContainsString('Última revisão editorial em <time datetime="2026-10-28T13:48:16+00:00">', $pt);
            self::assertStringContainsString('<a href="https://advpl.usinabr.com.br/pt/topic/valtype/">ValType</a>', $pt);
            self::assertStringContainsString('<a href="/pt/p/fwbreadcrumb">FWBreadCrumb</a>', $pt);

            // FWBreadCrumb has no Spanish edition, so the Spanish link opens the original one.
            // FWBreadCrumb não tem edição em espanhol, então o link em espanhol abre a original.
            $es = $get('/es/p/alltrim');
            self::assertStringContainsString('<a href="/pt/p/fwbreadcrumb">FWBreadCrumb</a>', $es);
            self::assertStringContainsString('<h2>Sintaxis</h2>', $es);
            self::assertStringContainsString('<h2>Good practices</h2>', $get('/en/p/alltrim'));

            $class = $get('/pt/p/fwbreadcrumb');
            self::assertStringContainsString('<details class="method" id="method-setpath">', $class);
            self::assertStringContainsString('<h2>Exemplo: SetPath</h2>', $class);
            self::assertStringContainsString('<a href="https://advpl.usinabr.com.br/pt/fina040-pontos-entrada/">FINA040</a>', $class);

            $entryPoint = $get('/pt/p/pe-f040fab');
            self::assertStringContainsString('<div class="type">Ponto de entrada</div>', $entryPoint);
            self::assertStringContainsString('<td>Contextual</td><td>Não</td><td>Quarto argumento de ExecBlock. (Contexto de execução)</td>', $entryPoint);
            self::assertStringContainsString('<h2>Armadilhas</h2>', $entryPoint);

            // Code stored with literal "\n" sequences becomes real lines.
            // Código guardado com sequências "\n" literais vira linhas reais.
            self::assertStringContainsString("DbSetOrder(<span class=\"tok-number\">1</span>)\nDbSeek(", $get('/pt/p/dbseek'));
            self::assertStringContainsString('Versão atual', $get('/pt/p/duplicado'));
        } finally {
            unlink($database);
        }
    }

    public function test_runs_are_deterministic_and_a_representative_set_can_be_selected(): void
    {
        Importer::run(self::SITE, $this->out, [], 200, '', self::CREATED);
        $first = (string) file_get_contents($this->out.'/advpl-guide-001.zip');
        Importer::run(self::SITE, $this->out, [], 200, '', self::CREATED);
        self::assertSame($first, (string) file_get_contents($this->out.'/advpl-guide-001.zip'));

        $summary = Importer::run(self::SITE, $this->out, ['alltrim', 'pe-f040fab', 'inexistente'], 200, 'https://docs.example.test', self::CREATED)['summary'];
        self::assertSame(2, $summary['imported']);
        self::assertContains('requested slug "inexistente" was not found', $summary['warnings']);
        self::assertStringContainsString('https://docs.example.test/en/p/alltrim [R=301,L]', (string) file_get_contents($this->out.'/redirects.htaccess'));
    }

    private function revision(string $pageId, string $language): string
    {
        $zip = new \ZipArchive();
        $zip->open($this->out.'/advpl-guide-001.zip');
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_starts_with($name, 'pages/'.$pageId.'/revisions/') && str_ends_with($name, '.'.$language.'.json')) {
                    return (string) $zip->getFromIndex($i);
                }
            }
        } finally {
            $zip->close();
        }

        return '';
    }
}
