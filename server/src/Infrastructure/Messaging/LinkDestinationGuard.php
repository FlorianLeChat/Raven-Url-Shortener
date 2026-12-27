<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Closure;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Enum\WebhookFormat;
use Symfony\Component\Stopwatch\Stopwatch;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Link\Exception\DestinationRateLimited;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Infrastructure\Persistence\LinkEventFailureCounter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Limits and counts what goes to the destinations of the link creators, webhooks and MQTT brokers alike.
 * Each destination receives at most the events a minute the administrator allows (see RateLimitSettings), whether
 *  the limits of the API are on or not: the limit protects the endpoint, which may belong to someone else than the
 *  link creator. The webhooks pointing at the same endpoint share its limit (see WebhookTarget::getEndpointKey()), so
 *  creating more of them sends no more events to it. A failure counts against the destination, disabled after
 *  `MAX_FAILURES` failures in a row (see LinkEventSubscription).
 * A Discord webhook also receives at most 30 events a minute, whatever the administrator allows: Discord refuses
 *  the messages past about that pace, and these refusals would disable a webhook that works.
 * Each destination also gets 10 seconds of delivery a minute, retries included: an endpoint that answers slowly
 *  without failing would otherwise hold a worker for up to 3 seconds on each of its events, and a few of them
 *  would delay the deliveries of every link. The last delivery of the minute may overrun the budget by its timeout.
 *  The destinations of the operator have the same budget, spent by their failures only (see LinkEventDeliveryHandler).
 * A destination only receives events while the administrator keeps its kind open for the instance (see
 *  InstanceSettings).
 * The limit fails open like the API limits (see LimiterListener).
 */
final readonly class LinkDestinationGuard
{
    public function __construct(
        private RateLimiterFactoryInterface $linkWebhookLimiter,
        private RateLimiterFactoryInterface $deliveryTimeLimiter,
        private RateLimiterFactoryInterface $discordLimiter,
        private LinkEventFailureCounter $failureCounter,
        private InstanceSettingsRepository $instanceSettings
    ) {
    }

    /**
     * Reads the settings of the instance deciding where the events go: the kinds of destination of the links the
     *  administrator keeps open, and the webhook and the MQTT broker of the operator.
     *
     * @author Claude
     */
    public function getSettings(): InstanceSettings
    {
        return $this->instanceSettings->get();
    }

    /**
     * Consumes an event of a limiter.
     *
     * @throws DestinationRateLimited When the limiter has no event left in the minute.
     *
     * @author Claude
     */
    private static function consumeLimiter(RateLimiterFactoryInterface $limiter, string $key): void
    {
        try {
            $limiter->create($key)->consume()->ensureAccepted();
        } catch (RateLimitExceededException $exception) {
            throw new DestinationRateLimited($exception->getRetryAfter()->getTimestamp() - time());
        }
    }

    /**
     * Consumes an event of the limit of the destination.
     * @throws DestinationRateLimited When the destination has used its events of the minute.
     */
    public function consume(Uuid $destinationId): void
    {
        if ($this->instanceSettings->get()->rateLimits->webhook > 0) {
            self::consumeLimiter($this->linkWebhookLimiter, $destinationId->toRfc4122());
        }
    }

    /**
     * Consumes an event of the limit of the endpoint of a webhook, then of the limit of Discord when it belongs to it.
     *
     * @throws DestinationRateLimited When the endpoint has used its events of the minute.
     *
     * @author Claude
     */
    public function consumeWebhook(WebhookTarget $target): void
    {
        $endpointKey = $target->getEndpointKey();

        if ($this->instanceSettings->get()->rateLimits->webhook > 0) {
            self::consumeLimiter($this->linkWebhookLimiter, $endpointKey);
        }

        if ($target->format === WebhookFormat::Discord) {
            self::consumeLimiter($this->discordLimiter, $endpointKey);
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
     *
     * @param Uuid|string $destination Identifier of the destination of a link, or name of the operator one.
     */
    public function hasDeliveryTime(Uuid|string $destination): bool
    {
        $limiter = $this->deliveryTimeLimiter->create((string) $destination);

        return $limiter->consume(0)->getRemainingTokens() > 0;
    }

    /**
     * Spends the time of a delivery from the budget of the destination, down to zero at most.
     *
     * @param Uuid|string $destination Identifier of the destination of a link, or name of the operator one.
     */
    public function spendDeliveryTime(Uuid|string $destination, float $milliseconds): void
    {
        $limiter = $this->deliveryTimeLimiter->create((string) $destination);
        $spentTime = min((int) ceil($milliseconds), $limiter->consume(0)->getRemainingTokens());

        if ($spentTime > 0) {
            $limiter->consume($spentTime);
        }
    }

    /**
     * Runs a test of the destination and spends its duration from the delivery time of the minute.
     *
     * @template T
     * @param Closure(): T $test
     * @return T
     * @throws DestinationRateLimited When the destination has no delivery time left, with the seconds until the next
     *  minute.
     *
     * @author Claude
     */
    public function runTest(Uuid $destinationId, Closure $test): mixed
    {
        $limit = $this->deliveryTimeLimiter->create((string) $destinationId)->consume(0);

        if ($limit->getRemainingTokens() <= 0) {
            throw new DestinationRateLimited(max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        }

        $timer = new Stopwatch(true)->start('test');
        $outcome = $test();

        $this->spendDeliveryTime($destinationId, $timer->getDuration());

        return $outcome;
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
