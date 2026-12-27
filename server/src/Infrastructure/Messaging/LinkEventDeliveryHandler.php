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
 *  DeliveryAttemptMiddleware. A destination that used its delivery time of the minute gets no attempt: its events are
 *  dropped. The destinations of the operator are tried as often and never counted. Only their failures spend their
 *  time, since they may receive every event of the instance: one that works loses none, and one that is down does not
 *  hold the workers, whose queue also carries the webhooks of the links and the emails.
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

    /**
     * Name of the webhook of the operator in the delivery times.
     *
     * @author Claude
     */
    public const string OPERATOR_WEBHOOK = 'operator_webhook';

    /**
     * Name of the MQTT broker of the operator in the delivery times.
     *
     * @author Claude
     */
    public const string OPERATOR_BROKER = 'operator_broker';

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
     * Tells whether a destination has delivery time left, and logs the events it drops when it has none.
     */
    private function hasDeliveryTime(Uuid|string $destination, string $host, int $count): bool
    {
        if ($this->guard->hasDeliveryTime($destination)) {
            return true;
        }

        $this->logger->warning('{host} used its delivery time of the minute: {count} event(s) dropped.', [
            'host' => $host,
            'count' => $count
        ]);

        return false;
    }

    /**
     * Spends the time of a delivery from the budget of the destination. A successful delivery to a destination of the
     *  operator spends none.
     */
    private function spendDeliveryTime(Uuid|string $destination, float $milliseconds, bool $isSuccessful): void
    {
        if ($destination instanceof Uuid || !$isSuccessful) {
            $this->guard->spendDeliveryTime($destination, $milliseconds);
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
        $destination = $target->webhookId ?? self::OPERATOR_WEBHOOK;

        if ($target === null || !$this->hasDeliveryTime($destination, $target->getHost(), 1)) {
            return;
        }

        $timer = new Stopwatch(true)->start('delivery');
        $statusCode = $this->webhookSender->send($target, $delivery->message, $attempt);
        $isSuccessful = WebhookPing::isSuccessful($statusCode);
        $isLastAttempt = $attempt > self::MAX_RETRIES;

        $this->spendDeliveryTime($destination, $timer->getDuration(), $isSuccessful);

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
        $destination = $target->brokerId ?? self::OPERATOR_BROKER;

        if ($messages === [] || !$this->hasDeliveryTime($destination, $target->host, count($messages))) {
            return;
        }

        $timer = new Stopwatch(true)->start('delivery');
        $isPublished = $this->mqttPublisher->publish($target, $messages);
        $isLastAttempt = $attempt > self::MAX_RETRIES;

        $this->spendDeliveryTime($destination, $timer->getDuration(), $isPublished);

        if ($target->brokerId !== null && ($isPublished || $isLastAttempt)) {
            $this->guard->recordOutcome(LinkMqttBroker::class, $target->brokerId, $target->failures, $isPublished);
        }

        if (!$isPublished) {
            throw new RuntimeException(sprintf('MQTT broker %s failed attempt %d.', $target->host, $attempt));
        }
    }
}
