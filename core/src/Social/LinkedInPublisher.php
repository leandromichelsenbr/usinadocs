<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Social;

use Closure;
use Throwable;

final class LinkedInPublisher implements NetworkPublisher
{
    /**
     * @param Closure(string, string, array, ?string): array $http
     */
    public function __construct(
        private readonly string $id,
        private readonly string $version,
        private readonly string $token,
        private readonly Closure $http,
    ) {
    }

    public function publish(array $article): array
    {
        if (!NetworkPublishResult::validCredentials($this->id, $this->token)
            || preg_match('/\A[0-9]{4}(?:0[1-9]|1[0-2])\z/', $this->version) !== 1) {
            return NetworkPublishResult::failure('configuration_invalid');
        }
        $url = NetworkPublishResult::articleUrl($article);
        $title = NetworkPublishResult::title($article);
        if ($url === null || $title === '') {
            return NetworkPublishResult::failure('article_invalid');
        }
        $summary = NetworkPublishResult::summary($article);

        // Escape the provider's markup characters and accept only numeric IDs in the organization URN.
        // Escapa caracteres de marcação do provedor e aceita somente IDs numéricos no URN da organização.
        $commentary = strtr(trim($title."\n\n".$summary), array_combine(
            str_split('\\|{}@[]()<>#*_~'),
            array_map(static fn (string $char): string => '\\'.$char, str_split('\\|{}@[]()<>#*_~')),
        ));
        $body = json_encode([
            'author' => 'urn:li:organization:'.$this->id,
            'commentary' => $commentary,
            'visibility' => 'PUBLIC',
            'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
            'content' => ['article' => ['source' => $url, 'title' => $title, 'description' => $summary]],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        try {
            $response = ($this->http)('POST', 'https://api.linkedin.com/rest/posts', [
                'Authorization: Bearer '.$this->token,
                'Content-Type: application/json',
                'LinkedIn-Version: '.$this->version,
                'X-Restli-Protocol-Version: 2.0.0',
            ], $body);
        } catch (Throwable) {
            return NetworkPublishResult::failure('post_unconfirmed', uncertain: true);
        }

        $status = (int) ($response['status'] ?? 0);
        if ($status !== 201) {
            return NetworkPublishResult::postFailure($status);
        }

        // LinkedIn returns the post URN in a header rather than the body. Header case is not significant.
        // O LinkedIn devolve o URN do post no cabeçalho, não no corpo. Maiúsculas no nome não importam.
        $ids = [];
        foreach (($response['headers'] ?? []) as $name => $value) {
            if (is_int($name) && is_string($value) && str_contains($value, ':')) {
                [$name, $value] = explode(':', $value, 2);
            }
            if (is_string($name) && strcasecmp($name, 'x-restli-id') === 0) {
                foreach ((array) $value as $id) {
                    if (is_string($id)) {
                        $ids[] = trim($id);
                    }
                }
            }
        }
        $id = count($ids) === 1 ? $ids[0] : '';
        if (preg_match('/\Aurn:li:(?:share|ugcPost):[0-9]+\z/', $id) !== 1) {
            return NetworkPublishResult::failure('remote_id_missing_or_invalid', uncertain: true);
        }

        return NetworkPublishResult::success($id, 'https://www.linkedin.com/feed/update/'.$id.'/');
    }
}
