<?php

declare(strict_types=1);

namespace UsinaDocs\Tools\AdvplGuide;

/**
 * Reads the AdvPL Guide content bundles exactly the way the guide's own router does: the main catalog
 * (includes/content.php, where a later entry with the same slug wins) plus the entry-point supplements
 * (includes/content-<code>.php for /topic/pe-<code>/ and the FINA565 public bundle).
 *
 * Lê os bundles de conteúdo do AdvPL Guia exatamente como o roteador do próprio guia: o catálogo principal
 * (includes/content.php, em que a entrada posterior com o mesmo slug prevalece) e os suplementos de pontos
 * de entrada (includes/content-<codigo>.php para /topic/pe-<codigo>/ e o bundle público da FINA565).
 */
final class BundleReader
{
    /** @var list<string> */
    public array $warnings = [];

    public function __construct(private readonly string $siteRoot)
    {
        if (!is_file($siteRoot.'/includes/content.php')) {
            throw new \InvalidArgumentException('includes/content.php not found under '.$siteRoot);
        }
    }

    /**
     * Returns the entries keyed by slug, in catalog order, and records superseded duplicates as warnings.
     * Devolve as entradas indexadas por slug, na ordem do catálogo, e registra duplicatas substituídas como avisos.
     *
     * @return array<string, array>
     */
    public function entries(): array
    {
        $entries = [];
        foreach ($this->catalog() as $entry) {
            if (!is_array($entry) || !is_string($entry['slug'] ?? null) || $entry['slug'] === '') {
                continue;
            }
            if (isset($entries[$entry['slug']])) {
                // The guide's router keeps the last match, so the importer does the same and says so.
                // O roteador do guia mantém a última ocorrência, então o importador faz o mesmo e avisa.
                $this->warnings[] = 'duplicate slug "'.$entry['slug'].'": the later catalog entry is used, as on the public site';
                unset($entries[$entry['slug']]);
            }
            $entries[$entry['slug']] = $entry;
        }

        // Supplements are consulted only for pe-<code> slugs the main catalog does not have.
        // Os suplementos só são consultados para slugs pe-<codigo> que o catálogo principal não tem.
        $supplements = glob($this->siteRoot.'/includes/content-*.php') ?: [];
        sort($supplements);
        $public = $this->siteRoot.'/includes/content-fina565-pes-public.php';
        foreach ($supplements as $file) {
            $code = substr(basename($file, '.php'), strlen('content-'));
            if ($code === 'fixes' || ($file !== $public && preg_match('/^[a-z0-9_]{2,40}$/', $code) !== 1)) {
                continue;
            }
            $slug = 'pe-'.$code;
            if ($file !== $public && isset($entries[$slug])) {
                continue;
            }
            try {
                $extra = $this->load($file);
            } catch (\Throwable $error) {
                $this->warnings[] = basename($file).': '.$error->getMessage();
                continue;
            }
            foreach ($extra as $item) {
                $itemSlug = is_array($item) ? ($item['slug'] ?? null) : null;
                if (!is_string($itemSlug) || !str_starts_with($itemSlug, 'pe-') || isset($entries[$itemSlug])) {
                    continue;
                }
                if ($file === $public || $itemSlug === $slug) {
                    $entries[$itemSlug] = $item;
                }
            }
        }

        return $entries;
    }

    /**
     * The public router applies includes/content-fixes.php to the catalog in place, so the importer does too.
     * O roteador público aplica includes/content-fixes.php ao catálogo no próprio lugar, e o importador também.
     */
    private function catalog(): array
    {
        $fixes = $this->siteRoot.'/includes/content-fixes.php';
        $previous = getcwd();
        chdir($this->siteRoot);
        try {
            $entries = (static function (string $catalog, string $fixes): array {
                ob_start();
                try {
                    $entries = require $catalog;
                    if (is_file($fixes)) {
                        require $fixes;
                    }
                } finally {
                    ob_end_clean();
                }

                return is_array($entries) ? $entries : [];
            })($this->siteRoot.'/includes/content.php', $fixes);
        } finally {
            if ($previous !== false) {
                chdir($previous);
            }
        }

        return array_values(array_filter($entries, 'is_array'));
    }

    /**
     * Bundles use local variables, so each one is required in an isolated scope from the site root.
     * Os bundles usam variáveis locais, então cada um é carregado em escopo isolado a partir da raiz do site.
     */
    private function load(string $file): array
    {
        $previous = getcwd();
        chdir($this->siteRoot);
        try {
            $data = (static function (string $path) {
                ob_start();
                try {
                    return require $path;
                } finally {
                    ob_end_clean();
                }
            })($file);
        } finally {
            if ($previous !== false) {
                chdir($previous);
            }
        }

        return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
    }
}
