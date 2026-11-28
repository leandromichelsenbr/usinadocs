<?php

declare(strict_types=1);

namespace UsinaDocs\Tools\AdvplGuide;

use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Content\ContentPackageService;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;

/**
 * Rehearses the migration on a throwaway installation of the core: imports every package through the same
 * service the panel uses, then requests every new address and every internal related link. It answers the
 * acceptance question "does any public URL break?" before anything reaches the staging server.
 *
 * Ensaia a migração em uma instalação descartável do núcleo: importa cada pacote pelo mesmo serviço do painel
 * e depois acessa cada endereço novo e cada link interno de relacionados. Responde à pergunta de aceite
 * "alguma URL pública quebra?" antes que algo chegue ao servidor de homologação.
 */
final class Verifier
{
    /**
     * @return array{imported: int, checked: int, broken: list<string>, errors: list<string>}
     */
    public static function run(string $corePath, string $outputDir): array
    {
        $database = tempnam(sys_get_temp_dir(), 'advpl-guide-verify-');
        $result = ['imported' => 0, 'checked' => 0, 'broken' => [], 'errors' => []];
        try {
            $db = Database::connect($database);
            Schema::migrate($db, $corePath);
            Schema::seed($db);
            $service = new ContentPackageService($db);
            foreach (glob($outputDir.'/advpl-guide-*.zip') ?: [] as $package) {
                $outcome = $service->import((string) file_get_contents($package));
                if (!$outcome['imported']) {
                    $result['errors'][] = basename($package).': '.implode('; ', $outcome['errors']);
                    continue;
                }
                $result['imported'] += (int) $outcome['pages'];
            }

            $app = AppFactory::create($corePath, $database);
            $factory = new ServerRequestFactory();
            $status = static fn (string $path): int => $app->handle($factory->createServerRequest('GET', $path))->getStatusCode();
            $paths = [];
            $csv = fopen($outputDir.'/url-inventory.csv', 'rb');
            fgetcsv($csv, null, ',', '"', '');
            while (($row = fgetcsv($csv, null, ',', '"', '')) !== false) {
                $paths[$row[2]] = 'inventory';
            }
            fclose($csv);
            // Related links that stay inside the core must open too, in every edition.
            // Os links de relacionados que ficam dentro do núcleo também precisam abrir, em todas as edições.
            foreach ($db->query("SELECT data FROM blocks WHERE type = 'related'")->fetchAll(\PDO::FETCH_COLUMN) as $data) {
                foreach (json_decode((string) $data, true)['items'] ?? [] as $item) {
                    if (str_starts_with((string) ($item['url'] ?? ''), '/')) {
                        $paths[(string) $item['url']] ??= 'related link';
                    }
                }
            }
            foreach ($paths as $path => $origin) {
                $result['checked']++;
                $code = $status($path);
                if ($code !== 200) {
                    $result['broken'][] = $path.' ('.$origin.', HTTP '.$code.')';
                }
            }
        } finally {
            @unlink($database);
        }

        return $result;
    }
}
