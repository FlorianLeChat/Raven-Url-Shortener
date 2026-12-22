<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

/**
 * Body of a webhook request and the headers that go with it.
 *
 * @author Claude
 */
final readonly class WebhookPayload
{
    /**
     * @param array<string, string> $headers
     *
     * @author Claude
     */
    public function __construct(
        public string $body,
        public array $headers
    ) {
    }
}
