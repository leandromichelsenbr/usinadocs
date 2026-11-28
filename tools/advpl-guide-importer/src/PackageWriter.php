<?php

declare(strict_types=1);

namespace UsinaDocs\Tools\AdvplGuide;

/**
 * Writes content packages in format 0.1 (docs/CONTENT-PACKAGE.md): manifest with an integrity inventory,
 * one folder per page, one revision file per language and checksums.sha256. The ZIP stores files without
 * compression, which is what the core's importer accepts.
 *
 * Grava pacotes de conteúdo no formato 0.1 (docs/CONTENT-PACKAGE.md): manifesto com inventário de integridade,
 * uma pasta por página, um arquivo de revisão por idioma e checksums.sha256. O ZIP guarda os arquivos sem
 * compressão, que é o que o importador do núcleo aceita.
 */
final class PackageWriter
{
    /**
     * @param list<array{page: array, revisions: array<string, array>}> $pages
     */
    public static function build(array $pages, string $createdAt): string
    {
        $files = [];
        $languages = [];
        $revisions = 0;
        foreach ($pages as $mapped) {
            $folder = 'pages/'.$mapped['page']['id'];
            $files[$folder.'/page.json'] = self::json($mapped['page']);
            foreach ($mapped['revisions'] as $revision) {
                $files[sprintf('%s/revisions/%04d.%s.json', $folder, $revision['number'], $revision['language'])] = self::json($revision);
                $languages[$revision['language']] = true;
                $revisions++;
            }
        }
        ksort($files);
        $inventory = [];
        foreach ($files as $path => $content) {
            $inventory[] = ['path' => $path, 'sha256' => hash('sha256', $content)];
        }
        $manifest = [
            'format' => 'usinadocs-content-package', 'format_version' => '0.1',
            // A stable id per content set lets operators recognize a repeated import of the same batch.
            // Um id estável por conjunto permite reconhecer uma importação repetida do mesmo lote.
            'package_id' => self::uuid(hash('sha256', implode("\n", array_column($inventory, 'sha256')))),
            'created_at' => $createdAt, 'created_by' => ['name' => 'AdvPL Guide importer'],
            'site' => ['id' => 'site-advpl-guide', 'name' => 'AdvPL Guia', 'slug' => 'advpl'],
            'default_language' => 'pt-BR', 'languages' => array_keys($languages),
            'contents' => ['pages' => count($pages), 'controlled_documents' => 0, 'courses' => 0, 'revisions' => $revisions, 'media' => 0],
            'files' => $inventory,
        ];
        $files = ['manifest.json' => self::json($manifest)] + $files;
        $lines = [];
        foreach ($files as $path => $content) {
            $lines[] = hash('sha256', $content).'  '.$path;
        }
        $files['checksums.sha256'] = implode("\n", $lines)."\n";

        return self::zip($files);
    }

    public static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    }

    private static function uuid(string $hex): string
    {
        $hex[12] = '5';
        $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'.substr($hex, 16, 4).'-'.substr($hex, 20, 12);
    }

    /** Stored ZIP entries (method 0, no flags), like the core's exporter. / Entradas ZIP armazenadas (método 0, sem flags), como no exportador do núcleo. */
    private static function zip(array $files): string
    {
        $body = '';
        $central = '';
        $offset = 0;
        foreach ($files as $name => $content) {
            $crc = (int) sprintf('%u', crc32($content));
            $size = strlen($content);
            $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $size, $size, strlen($name), 0).$name.$content;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $size, $size, strlen($name), 0, 0, 0, 0, 0, $offset).$name;
            $body .= $local;
            $offset += strlen($local);
        }

        return $body.$central.pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), strlen($body), 0);
    }
}
