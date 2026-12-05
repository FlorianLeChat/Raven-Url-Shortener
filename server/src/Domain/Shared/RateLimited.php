<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Refusal of an attempt made too soon after the previous ones: it tells when to try again.
 */
abstract class RateLimited extends DomainException
{
    /**
     * @param int $retryAfter Seconds to wait before the next attempt.
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        public readonly int $retryAfter,
        string $translationKey,
        array $parameters = [],
        ?string $translationDomain = null
    ) {
        parent::__construct($translationKey, $parameters, $translationDomain);
    }
}
