<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

/**
 * Outcome of a `link.ping` sent to a webhook: the status code of the answer, null when the endpoint could not
 *  be reached, and whether the endpoint accepted the event.
 */
final readonly class WebhookPing
{
    public bool $delivered;

    public function __construct(
        public ?int $statusCode
    ) {
        $this->delivered = self::isSuccessful($statusCode);
    }

    /**
     * Tells whether an endpoint accepted an event, with a 2xx status.
     */
    public static function isSuccessful(?int $statusCode): bool
    {
        return $statusCode !== null && $statusCode >= 200 && $statusCode < 300;
    }
}
