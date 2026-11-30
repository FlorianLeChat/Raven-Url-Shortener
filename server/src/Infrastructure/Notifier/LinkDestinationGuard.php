<?php

namespace App\Infrastructure\Notifier;

use Symfony\Component\Uid\Uuid;
use App\Infrastructure\Repository\LinkEventFailureCounter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Limits and counts what goes to the destinations of the link creators, webhooks and MQTT brokers alike.
 * Each destination receives at most `RATE_LIMIT_WEBHOOK` events a minute, whatever `RATE_LIMIT_ENABLED` says:
 *  the limit protects the endpoint, which may belong to someone else than the link creator. A failure counts
 *  against the destination, disabled after `MAX_FAILURES` failures in a row (see LinkEventSubscription).
 */
final readonly class LinkDestinationGuard
{
    /**
     * @param int $rateLimit `RATE_LIMIT_WEBHOOK`, 0 for no limit.
     */
    public function __construct(
        private int $rateLimit,
        private RateLimiterFactoryInterface $linkWebhookLimiter,
        private LinkEventFailureCounter $failureCounter
    ) {
    }

    /**
     * Consumes an event of the limit of the destination.
     * @throws RateLimitExceededException When the destination has used its events of the minute.
     */
    public function consume(Uuid $destinationId): void
    {
        if ($this->rateLimit > 0) {
            $this->linkWebhookLimiter->create($destinationId->toRfc4122())->consume()->ensureAccepted();
        }
    }

    /**
     * Consumes an event of the limit of the destination, and tells whether it was within the limit.
     */
    public function tryConsume(Uuid $destinationId): bool
    {
        try {
            $this->consume($destinationId);
        } catch (RateLimitExceededException) {
            return false;
        }

        return true;
    }

    /**
     * Counts a failure against the destination, or clears its failures after a success when it has some,
     *  so a healthy destination costs no write.
     *
     * @param class-string $entityClass LinkWebhook or LinkMqttBroker.
     * @param int $failures Failures in a row of the destination before this attempt.
     */
    public function recordOutcome(string $entityClass, Uuid $destinationId, int $failures, bool $isSuccessful): void
    {
        if (!$isSuccessful) {
            $this->failureCounter->increment($entityClass, $destinationId);
        } elseif ($failures > 0) {
            $this->failureCounter->reset($entityClass, $destinationId);
        }
    }
}
