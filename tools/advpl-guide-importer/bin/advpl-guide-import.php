<?php

declare(strict_types=1);

// Command line entry point of the AdvPL Guide importer. It never writes to a Usina Docs database: it produces
// packages that an editor previews and imports through the panel, like any other content package.
// Ponto de entrada de linha de comando do importador do AdvPL Guia. Ele nunca grava em um banco do Usina Docs:
// gera pacotes que um editor confere na prévia e importa pelo painel, como qualquer outro pacote de conteúdo.

use UsinaDocs\Tools\AdvplGuide\Importer;

foreach (['BundleReader', 'PageMapper', 'PackageWriter', 'Importer'] as $class) {
    require_once dirname(__DIR__).'/src/'.$class.'.php';
}

$options = getopt('', ['source:', 'out:', 'only:', 'batch:', 'new-origin:', 'help']);
if (isset($options['help']) || !isset($options['source'], $options['out'])) {
    fwrite(STDERR, <<<'TXT'
        Usage: php bin/advpl-guide-import.php --source=/path/to/advpl-usinabr-site --out=/path/to/output
                 [--only=alltrim,fwbreadcrumb,pe-f040fab] [--batch=200] [--new-origin=https://docs.example]

        --only        import only these slugs (a representative set); default: every entry
        --batch       pages per package (default 200), so each upload stays small
        --new-origin  absolute origin for redirect targets; default keeps paths on the same host

        TXT);
    exit(isset($options['help']) ? 0 : 2);
}

$only = isset($options['only']) ? array_values(array_filter(array_map('trim', explode(',', (string) $options['only'])))) : [];
$result = Importer::run((string) $options['source'], (string) $options['out'], $only, (int) ($options['batch'] ?? 200), (string) ($options['new-origin'] ?? ''));
$summary = $result['summary'];
printf("Entries: %d · imported: %d (%d editions) · skipped: %d · media to migrate: %d\n",
    $summary['entries'], $summary['imported'], $summary['editions'], $summary['skipped'], $summary['media_to_migrate']);
foreach ($summary['content_types'] as $type => $count) {
    printf("  %-12s %d\n", $type, $count);
}
printf("Files written to %s: %s\n", $options['out'], implode(', ', $result['files']));
if ($summary['warnings'] !== []) {
    printf("%d warnings, see report.json\n", count($summary['warnings']));
}
