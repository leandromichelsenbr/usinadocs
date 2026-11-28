<?php

declare(strict_types=1);

// Rehearses the import on a temporary core installation and checks that every new address answers 200.
// It needs the core's dependencies (composer install in core/). Exit code 1 means something must be fixed.
// Ensaia a importação em uma instalação temporária do núcleo e confere se cada endereço novo responde 200.
// Precisa das dependências do núcleo (composer install em core/). Código de saída 1 indica algo a corrigir.

use UsinaDocs\Tools\AdvplGuide\Verifier;

$options = getopt('', ['out:', 'core:']);
if (!isset($options['out'])) {
    fwrite(STDERR, "Usage: php bin/advpl-guide-verify.php --out=/path/to/output [--core=../../core]\n");
    exit(2);
}
$core = realpath((string) ($options['core'] ?? dirname(__DIR__, 3).'/core'));
if ($core === false || !is_file($core.'/vendor/autoload.php')) {
    fwrite(STDERR, "Core dependencies not found; run composer install in core/.\n");
    exit(2);
}
require $core.'/vendor/autoload.php';
require_once dirname(__DIR__).'/src/Verifier.php';
$_SESSION = [];

$result = Verifier::run($core, (string) $options['out']);
printf("Imported %d pages; checked %d addresses; %d broken; %d package errors\n", $result['imported'], $result['checked'], count($result['broken']), count($result['errors']));
foreach (array_merge($result['errors'], $result['broken']) as $line) {
    echo '  '.$line."\n";
}
exit($result['broken'] === [] && $result['errors'] === [] ? 0 : 1);
