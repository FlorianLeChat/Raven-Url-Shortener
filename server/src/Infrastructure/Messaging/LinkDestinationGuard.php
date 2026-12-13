<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Exception\DestinationRateLimited;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Infrastructure\Persistence\LinkEventFailureCounter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Limits and counts what goes to the destinations of the link creators, webhooks and MQTT brokers alike.
 * Each destination receives at most `RATE_LIMIT_WEBHOOK` events a minute, whatever `RATE_LIMIT_ENABLED` says:
 *  the limit protects the endpoint, which may belong to someone else than the link creator. A failure counts
 *  against the destination, disabled after `MAX_FAILURES` failures in a row (see LinkEventSubscription).
 * Each destination also gets 10 seconds of delivery a minute, retries included: an endpoint that answers slowly
 *  without failing would otherwise hold a worker for up to 3 seconds on each of its events, and a few of them
 *  would delay the deliveries of every link. The last delivery of the minute may overrun the budget by its timeout.
 * A destination only receives events while the administrator keeps its kind open for the instance (see InstanceSettings).
 * The limit fails open like the API limits (see LimiterListener).
 */
final readonly class LinkDestinationGuard
{
    /**
     * @param int $rateLimit `RATE_LIMIT_WEBHOOK`, 0 for no limit.
     */
    public function __construct(
        private int $rateLimit,
        private RateLimiterFactoryInterface $linkWebhookLimiter,
        private RateLimiterFactoryInterface $deliveryTimeLimiter,
        private LinkEventFailureCounter $failureCounter,
        private InstanceSettingsRepository $instanceSettings
    ) {
    }

    /**
     * Tells which kinds of destination the administrator keeps open for the instance: the webhooks, then the MQTT
     *  brokers of the links.
     *
     * @return array{bool, bool}
     *
     * @author Claude
     */
    public function getOpenDestinations(): array
    {
        $settings = $this->instanceSettings->get();

        return [$settings->webhooks, $settings->mqtt];
    }

    /**
     * Consumes an event of the limit of the destination.
     * @throws DestinationRateLimited When the destination has used its events of the minute.
     */
    public function consume(Uuid $destinationId): void
    {
        if ($this->rateLimit > 0) {
            try {
                $this->linkWebhookLimiter->create($destinationId->toRfc4122())->consume()->ensureAccepted();
            } catch (RateLimitExceededException $exception) {
                throw new DestinationRateLimited($exception->getRetryAfter()->getTimestamp() - time());
            }
        }
    }

    /**
     * Consumes an event of the limit of the destination, and tells whether it was within the limit.
     */
    public function tryConsume(Uuid $destinationId): bool
    {
        try {
            $this->consume($destinationId);
        } catch (DestinationRateLimited) {
            return false;
        }

        return true;
    }

    /**
     * Tells whether the destination has delivery time left in the current minute.
     */
    public function hasDeliveryTime(Uuid $destinationId): bool
    {
        $limiter = $this->deliveryTimeLimiter->create($destinationId->toRfc4122());

        return $limiter->consume(0)->getRemainingTokens() > 0;
    }

    /**
     * Spends the time of a delivery from the budget of the destination, down to zero at most.
     */
    public function spendDeliveryTime(Uuid $destinationId, float $milliseconds): void
    {
        $limiter = $this->deliveryTimeLimiter->create($destinationId->toRfc4122());
        $spentTime = min((int) ceil($milliseconds), $limiter->consume(0)->getRemainingTokens());

        if ($spentTime > 0) {
            $limiter->consume($spentTime);
        }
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
