<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Entity\LinkMqttBroker;
use Symfony\Component\Stopwatch\Stopwatch;
use App\Domain\Link\ValueObject\WebhookPing;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RuntimeException;
use App\Infrastructure\Persistence\Repository\LinkWebhookRepository;
use App\Infrastructure\Persistence\Repository\LinkMqttBrokerRepository;

/**
 * Delivers the events of the links queued by LinkEventNotifier, in the `worker` service. A failed delivery throws,
 *  so the retry strategy of the `async` transport tries it again up to `MAX_RETRIES` times; after the last attempt,
 *  Messenger moves the message to the `failed` queue and the failure counts against the destination of the link,
 *  which a success clears (see LinkDestinationGuard). The number of the attempt comes from
 *  DeliveryAttemptMiddleware. A destination of a link that used its delivery time of the minute gets no attempt:
 *  its events are dropped. The destinations of the operator are tried as often, never timed and never counted.
 * Each attempt reads the destination again: the one of the operator from the settings of the instance, skipped once
 *  the administrator turned it off, and the one of the link, going to its current URL, secret or broker settings,
 *  skips the events the destination was disabled or unsubscribed from meanwhile, and counts its current failures.
 *  A destination deleted with its link meanwhile, such as for `link.deleted`, gets the copy queued with the event.
 */
final readonly class LinkEventDeliveryHandler
{
    /**
     * Retries of a failed delivery by the `async` transport, after about 1, 4 and 16 seconds.
     */
    public const int MAX_RETRIES = 3;

    public function __construct(
        private LoggerInterface $logger,
        private MqttPublisher $mqttPublisher,
        private WebhookSender $webhookSender,
        private LinkDestinationGuard $guard,
        private LinkWebhookRepository $webhookRepository,
        private LinkMqttBrokerRepository $brokerRepository,
        private InstanceSettingsRepository $settings
    ) {
    }

    /**
     * Finds the webhook the attempt goes to: the operator one, the current state of the webhook of the link,
     *  or the queued copy of a webhook deleted meanwhile.
     *
     * @return WebhookTarget|null Null when the webhook, of the operator or of the link, no longer receives the event.
     */
    private function findWebhookTarget(DeliverLinkEvent $delivery): ?WebhookTarget
    {
        $target = $delivery->target;

        if ($target === null) {
            $operatorWebhook = $this->settings->get()->operatorWebhook;

            return $operatorWebhook->isActive()
                ? new WebhookTarget(
                    $operatorWebhook->url,
                    (string) $operatorWebhook->secret,
                    format: $operatorWebhook->format
                )
                : null;
        }

        $webhook = $target->webhookId === null ? null : $this->webhookRepository->find($target->webhookId);

        if ($webhook === null) {
            return $target;
        }

        return $webhook->receives($delivery->message->event) ? WebhookTarget::fromWebhook($webhook) : null;
    }

    /**
     * Finds the broker the attempt goes to, like findWebhookTarget(), with the events it still receives.
     *
     * @return array{MqttTarget, LinkEventMessage[]}
     */
    private function findMqttTarget(PublishLinkEvents $publication): array
    {
        $target = $publication->target;

        if ($target === null) {
            $operatorMqtt = $this->settings->get()->operatorMqtt;
            $messages = $operatorMqtt->isActive() ? $publication->messages : [];

            return [MqttTarget::forOperator($operatorMqtt), $messages];
        }

        $broker = $target->brokerId === null ? null : $this->brokerRepository->find($target->brokerId);

        if ($broker === null) {
            return [$target, $publication->messages];
        }

        $messages = array_filter(
            $publication->messages,
            static fn (LinkEventMessage $message): bool => $broker->receives($message->event)
        );

        return [MqttTarget::fromBroker($broker), array_values($messages)];
    }

    /**
     * Tells whether a destination of a link has delivery time left, and logs the events it drops when it has none.
     *  The operator destinations are never timed.
     */
    private function hasDeliveryTime(?Uuid $destinationId, string $host, int $count): bool
    {
        if ($destinationId === null || $this->guard->hasDeliveryTime($destinationId)) {
            return true;
        }

        $this->logger->warning('{host} used its delivery time of the minute: {count} event(s) dropped.', [
            'host' => $host,
            'count' => $count
        ]);

        return false;
    }

    /**
     * Spends the time of a delivery from the budget of a destination of a link.
     */
    private function spendDeliveryTime(?Uuid $destinationId, float $milliseconds): void
    {
        if ($destinationId !== null) {
            $this->guard->spendDeliveryTime($destinationId, $milliseconds);
        }
    }

    /**
     * Sends the event to the webhook.
     * @param int $attempt Number of the attempt, given by DeliveryAttemptMiddleware.
     * @throws RuntimeException When the webhook fails, so the transport tries the delivery again.
     */
    #[AsMessageHandler]
    public function deliverToWebhook(DeliverLinkEvent $delivery, int $attempt = 1): void
    {
        $target = $this->findWebhookTarget($delivery);

        if ($target === null || !$this->hasDeliveryTime($target->webhookId, $target->getHost(), 1)) {
            return;
        }

        $timer = new Stopwatch(true)->start('delivery');
        $statusCode = $this->webhookSender->send($target, $delivery->message, $attempt);
        $isSuccessful = WebhookPing::isSuccessful($statusCode);
        $isLastAttempt = $attempt > self::MAX_RETRIES;

        $this->spendDeliveryTime($target->webhookId, $timer->getDuration());

        if ($target->webhookId !== null && ($isSuccessful || $isLastAttempt)) {
            $this->guard->recordOutcome(LinkWebhook::class, $target->webhookId, $target->failures, $isSuccessful);
        }

        if (!$isSuccessful) {
            throw new RuntimeException(sprintf('Webhook %s failed attempt %d.', $target->getHost(), $attempt));
        }
    }

    /**
     * Publishes the events on the broker over one connection.
     * @param int $attempt Number of the attempt, given by DeliveryAttemptMiddleware.
     * @throws RuntimeException When the broker fails, so the transport tries the publication again.
     */
    #[AsMessageHandler]
    public function publishOnBroker(PublishLinkEvents $publication, int $attempt = 1): void
    {
        [$target, $messages] = $this->findMqttTarget($publication);

        if ($messages === [] || !$this->hasDeliveryTime($target->brokerId, $target->host, count($messages))) {
            return;
        }

        $timer = new Stopwatch(true)->start('delivery');
        $isPublished = $this->mqttPublisher->publish($target, $messages);
        $isLastAttempt = $attempt > self::MAX_RETRIES;

        $this->spendDeliveryTime($target->brokerId, $timer->getDuration());

        if ($target->brokerId !== null && ($isPublished || $isLastAttempt)) {
            $this->guard->recordOutcome(LinkMqttBroker::class, $target->brokerId, $target->failures, $isPublished);
        }

        if (!$isPublished) {
            throw new RuntimeException(sprintf('MQTT broker %s failed attempt %d.', $target->host, $attempt));
        }
    }
}
