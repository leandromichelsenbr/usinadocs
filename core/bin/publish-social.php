<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Social\ArticleLinks;
use UsinaDocs\Core\Social\LinkedInOAuth;
use UsinaDocs\Core\Social\SocialEnvironment;
use UsinaDocs\Core\Social\SocialHttp;
use UsinaDocs\Core\Social\SocialPublication;
use UsinaDocs\Core\Social\SocialPublisher;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
Dotenv::createImmutable($root)->safeLoad();

// Legacy cron arguments are intentionally ignored: only the new company-scoped environment enables sends.
// Argumentos antigos do cron são ignorados de propósito: só o ambiente novo, restrito à empresa, libera envios.
$origin = ArticleLinks::origin($_ENV['USINADOCS_PUBLIC_ORIGIN'] ?? '');
$dbPath = $_ENV['USINADOCS_DB_PATH'] ?? 'database/database.sqlite';
if (!str_starts_with($dbPath, DIRECTORY_SEPARATOR) && preg_match('/^[A-Za-z]:/', $dbPath) !== 1) {
    $dbPath = $root.DIRECTORY_SEPARATOR.$dbPath;
}
if ($origin === null || !str_starts_with($origin, 'https://') || !extension_loaded('curl') || !is_file($dbPath)) {
    fwrite(STDERR, "Social worker configuration is incomplete.\n");
    exit(1);
}

// Serialize runs so an overlapping cron cannot refresh a token or flood a provider in parallel.
// Serializa as execuções para que crons sobrepostos não renovem o token nem sobrecarreguem a rede em paralelo.
$lock = fopen($dbPath.'.social.lock', 'c');
if ($lock === false) exit(1);
if (!flock($lock, LOCK_EX | LOCK_NB)) exit(0);
try {
    $env = SocialEnvironment::load($_ENV);
    $db = Database::connect($dbPath);
    (new SocialPublisher(new SocialPublication($db)))->run($origin, $env, new LinkedInOAuth($db, $env), SocialHttp::request(...));
} catch (Throwable) {
    fwrite(STDERR, "Social worker failed; check the private configuration and migrations.\n");
    exit(1);
} finally {
    fclose($lock);
}
