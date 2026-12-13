<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Social;

use Dotenv\Dotenv;
use RuntimeException;

/**
 * Load the same private settings in FPM and cron without falling back to the legacy bearer-token file.
 * Carrega a mesma configuração privada no FPM e no cron sem recorrer ao arquivo legado de tokens.
 */
final class SocialEnvironment
{
    public static function load(array $env): array
    {
        $path = $env['USINADOCS_SOCIAL_ENV_FILE'] ?? getenv('USINADOCS_SOCIAL_ENV_FILE') ?: '/etc/usina/news-social.env';
        if (is_string($path) && is_file($path) && is_readable($path)) {
            try {
                $file = Dotenv::parse((string) file_get_contents($path));
            } catch (\Throwable) {
                throw new RuntimeException('Invalid private social configuration.');
            }
        }
        $keys = ['FB_APP_ID','FB_APP_SECRET','FB_PAGE_ID','FB_PAGE_ACCESS_TOKEN','FB_API_VERSION',
            'LI_CLIENT_ID','LI_CLIENT_SECRET','LI_ORGANIZATION_ID','LI_REDIRECT_URI','LI_ENABLED','LI_API_VERSION','SOCIAL_TOKEN_KEY'];
        $values = [];
        foreach ($keys as $key) {
            $value = $env[$key] ?? ($file[$key] ?? null) ?? getenv($key);
            if (is_string($value)) $values[$key] = $value;
        }
        return $values;
    }

    public static function destination(array $env, string $network): ?string
    {
        $id = $env[$network === 'linkedin' ? 'LI_ORGANIZATION_ID' : 'FB_PAGE_ID'] ?? null;
        return is_string($id) && preg_match('/\A[1-9][0-9]{0,24}\z/', $id) ? $id : null;
    }

    public static function linkedinEnabled(array $env): bool
    {
        return filter_var($env['LI_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}
