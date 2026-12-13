<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Tests;

use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use UsinaDocs\Core\AppFactory;
use UsinaDocs\Core\Infrastructure\Database;
use UsinaDocs\Core\Infrastructure\Schema;
use UsinaDocs\Core\Media\MediaLibrary;

final class ImagePreviewTest extends TestCase
{
    public function test_previews_resize_and_cache_an_existing_upload_while_preserving_the_original(): void
    {
        if (!function_exists('imagewebp') || !(gd_info()['WebP Support'] ?? false)) {
            self::markTestSkipped('GD with WebP support is required.');
        }

        // EN: Use a legacy PNG selected for a card and exercise the public media routes.
        // PT: Usa um PNG já cadastrado e selecionado para uma chamada e exercita as rotas públicas de mídia.
        $root = sys_get_temp_dir().'/usinadocs-preview-'.bin2hex(random_bytes(8));
        mkdir($root.'/templates', 0700, true);
        try {
            $databasePath = $root.'/test.sqlite';
            $database = Database::connect($databasePath);
            Schema::migrate($database, dirname(__DIR__));
            $image = imagecreatetruecolor(1024, 512);
            imagealphablending($image, false);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 80, 40, 140, 63));
            imagesavealpha($image, true);
            $fixture = $root.'/cover.png';
            imagepng($image, $fixture, 0);
            $original = file_get_contents($fixture);
            $media = new MediaLibrary($database, $root.'/storage/media');
            $id = $media->store($fixture, 'cover.png', 'Cover');
            $app = AppFactory::create($root, $databasePath);
            $factory = new ServerRequestFactory();
            $request = static fn (string $method, string $suffix) =>
                $factory->createServerRequest($method, 'https://example.test/media/'.$id.$suffix);

            $response = $app->handle($request('GET', '?preview=256'));
            $body = (string) $response->getBody();
            self::assertSame(200, $response->getStatusCode());
            self::assertSame('image/webp', $response->getHeaderLine('Content-Type'));
            self::assertSame((string) strlen($body), $response->getHeaderLine('Content-Length'));
            self::assertLessThan(strlen($original), strlen($body));
            self::assertSame([256, 128], array_slice(getimagesizefromstring($body), 0, 2));
            $decoded = imagecreatefromstring($body);
            self::assertSame(63, imagecolorsforindex($decoded, imagecolorat($decoded, 0, 0))['alpha']);

            // EN: A repeat visit may reuse the derivative and the original stays byte-identical.
            // PT: Uma nova visita pode reutilizar a miniatura e o original continua idêntico byte a byte.
            self::assertSame('public, max-age=604800', $response->getHeaderLine('Cache-Control'));
            self::assertSame($body, (string) $app->handle($request('GET', '?preview=256'))->getBody());
            self::assertSame('', (string) $app->handle($request('HEAD', '?preview=256'))->getBody());
            self::assertSame($original, (string) $app->handle($request('GET', ''))->getBody());
            self::assertSame(404, $app->handle($request('GET', '?preview=257'))->getStatusCode());
            self::assertSame(404, $app->handle($request('GET', '?preview[]=256'))->getStatusCode());
        } finally {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($root);
        }
    }
}
