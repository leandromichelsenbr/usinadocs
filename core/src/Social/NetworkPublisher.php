<?php

declare(strict_types=1);

namespace UsinaDocs\Core\Social;

interface NetworkPublisher
{
    /**
     * An uncertain response may have created a remote post, so callers must not retry it.
     * Uma resposta incerta pode ter criado um post remoto; por isso, não deve ser reenviada.
     *
     * @param array{title: string, summary: string, url: string} $article
     * @return array{ok: bool, remote_id: ?string, url: ?string, error: ?string, retryable: bool, uncertain: bool}
     */
    public function publish(array $article): array;
}
