<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Media;

final class ImagePreview
{
    private const MAX_PIXELS = 12_000_000;

    public static function supportsWidth(string $width): bool
    {
        // EN: A fixed set matches the public srcsets and bounds disk and CPU use per asset.
        // PT: Um conjunto fixo acompanha os srcsets públicos e limita o uso de disco e CPU por imagem.
        return in_array($width, ['128', '256', '320', '640', '768', '960'], true);
    }

    public static function path(string $source, int $width): ?string
    {
        $directory = dirname($source).'/.previews';
        // EN: Versions let a future encoder change invalidate previews without modifying originals.
        // PT: A versão permite invalidar miniaturas em uma futura troca do encoder sem alterar os originais.
        $target = $directory.'/v1-'.$width.'-'.basename($source).'.webp';
        if (is_file($target)) {
            return $target;
        }
        if (!function_exists('imagewebp') || !(gd_info()['WebP Support'] ?? false)) {
            return null;
        }

        $info = @getimagesize($source);
        if ($info === false || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        // EN: GD drops orientation metadata and animation. Keep these originals readable as uploaded.
        // PT: O GD descarta metadados de orientação e animação. Mantém esses originais como foram enviados.
        $input = match ($info[2]) {
            IMAGETYPE_JPEG => self::readJpeg($source),
            IMAGETYPE_PNG => self::readStatic($source, 'acTL'),
            IMAGETYPE_WEBP => self::readStatic($source, 'ANIM'),
            default => false,
        };
        if ($input === false) {
            return null;
        }

        // EN: Keep the source proportions and transparency, and never enlarge a small upload.
        // PT: Mantém as proporções e a transparência da origem e evita ampliar um arquivo pequeno.
        $output = imagescale($input, min($width, $info[0]));
        if ($output === false) {
            return null;
        }
        imagesavealpha($output, true);

        if (!is_dir($directory) && !@mkdir($directory, 0775) && !is_dir($directory)) {
            return null;
        }
        $temporary = @tempnam($directory, 'preview-');
        if ($temporary === false) {
            return null;
        }
        try {
            // EN: Publish atomically so a simultaneous request can only read a complete image.
            // PT: Publica de forma atômica para que uma requisição simultânea leia apenas imagens completas.
            if (dirname($temporary) !== realpath($directory) || !@imagewebp($output, $temporary, 78)) {
                return null;
            }
            $bytes = filesize($temporary);
            if ($bytes === false || $bytes === 0 || $bytes >= filesize($source)) {
                return null;
            }
            return @rename($temporary, $target) ? $target : null;
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private static function readJpeg(string $source): \GdImage|false
    {
        if (!function_exists('exif_read_data')) {
            return false;
        }
        $exif = @exif_read_data($source);
        return ($exif['Orientation'] ?? 1) === 1 ? @imagecreatefromjpeg($source) : false;
    }

    private static function readStatic(string $source, string $animationChunk): \GdImage|false
    {
        $data = @file_get_contents($source);
        return $data !== false && !str_contains($data, $animationChunk) ? @imagecreatefromstring($data) : false;
    }
}
