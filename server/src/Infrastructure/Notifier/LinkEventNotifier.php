<?php

namespace App\Infrastructure\Notifier;

use App\Domain\Entity\Link;
use Psr\Log\LoggerInterface;
use App\Domain\Enum\LinkEvent;
use Symfony\Component\Uid\Uuid;
use App\Domain\Entity\LinkWebhook;
use App\Domain\Entity\LinkMqttBroker;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Sends the events of the links to their destinations: the webhook of the operator (`ADMIN_WEBHOOK_*`)
 *  and its MQTT broker (`ADMIN_MQTT_*`) receive every event of every link unless `ADMIN_WEBHOOK_EVENTS`
 *  or `ADMIN_MQTT_EVENTS` narrows them, and the webhook and the MQTT broker of a link receive the events
 *  its owner subscribed them to, within the limits of LinkDestinationGuard.
 * Events are queued during the request and sent on `kernel.terminate` (see `config/services.php`), once the response
 *  is sent: a slow endpoint never delays the visitor. The scheduled tasks send theirs on `console.terminate`.
 */
final class LinkEventNotifier
{
    /**
     * @var array<int, array{LinkEventMessage, WebhookTarget|null, MqttTarget|null}> Events waiting for the end
     *  of the request, each with the webhook and the MQTT broker of its link when they receive the event.
     */
    private array $queue = [];

    /**
     * @param bool $isWebhookEnabled Whether the operator enabled its webhook (`ADMIN_WEBHOOK_ENABLED`).
     * @param string $operatorUrl `ADMIN_WEBHOOK_URL`, empty when the operator has no webhook.
     * @param string $operatorSecret `ADMIN_WEBHOOK_SECRET`, signing the requests of the operator webhook.
     * @param string[] $operatorEvents `ADMIN_WEBHOOK_EVENTS`, empty for every event.
     * @param string[] $mqttEvents `ADMIN_MQTT_EVENTS`, empty for every event.
     */
    public function __construct(
        private readonly bool $isWebhookEnabled,
        private readonly string $operatorUrl,
        private readonly string $operatorSecret,
        private readonly array $operatorEvents,
        private readonly array $mqttEvents,
        private readonly LoggerInterface $logger,
        private readonly MqttPublisher $mqttPublisher,
        private readonly WebhookSender $webhookSender,
        private readonly LinkDestinationGuard $guard
    ) {
    }

    /**
     * Tells whether a destination of the operator takes the event, given the events it was narrowed to.
     *
     * @param string[] $events
     */
    private static function isSubscribed(array $events, LinkEvent $event): bool
    {
        return $events === [] || in_array($event->value, array_map('trim', $events), true);
    }

    /**
     * Tells whether the operator webhook receives events: enabled, with a URL.
     */
    private function hasOperatorWebhook(): bool
    {
        return $this->isWebhookEnabled && $this->operatorUrl !== '';
    }

    /**
     * Sends the event to the webhook of a link within its limit, and counts the outcome against it.
     */
    private function sendToWebhook(Uuid $webhookId, WebhookTarget $target, LinkEventMessage $message): void
    {
        if (!$this->guard->tryConsume($webhookId)) {
            $this->logger->warning('Webhook {url} rate limited: {event} is dropped.', [
                'url' => $target->url,
                'event' => $message->event->value
            ]);

            return;
        }

        $isSuccessful = WebhookSender::isSuccessful($this->webhookSender->send($target, $message));

        $this->guard->recordOutcome(LinkWebhook::class, $webhookId, $target->failures, $isSuccessful);
    }

    /**
     * Publishes the events of each link broker over one connection, and counts the outcome against it.
     *
     * @param array<string, array{Uuid, MqttTarget, LinkEventMessage[]}> $brokers
     */
    private function publishToBrokers(array $brokers): void
    {
        foreach ($brokers as [$brokerId, $target, $messages]) {
            $isSuccessful = $this->mqttPublisher->publish($target, $messages);

            $this->guard->recordOutcome(LinkMqttBroker::class, $brokerId, $target->failures, $isSuccessful);
        }
    }

    /**
     * Queues the event of the link, described as the link is now. An event no destination takes is not built:
     *  describing the link costs a query, on every visit.
     *
     * @param array<string, mixed> $data Details of the event.
     */
    public function notify(LinkEvent $event, Link $link, array $data = []): void
    {
        $webhook = $link->apiKey?->webhook;
        $broker = $link->apiKey?->mqttBroker;

        $webhookTarget = $webhook?->receives($event) === true ? WebhookTarget::fromWebhook($webhook) : null;
        $mqttTarget = $broker?->receives($event) === true ? MqttTarget::fromBroker($broker) : null;

        $hasOperator = $this->hasOperatorWebhook() || $this->mqttPublisher->isEnabled();

        if ($webhookTarget === null && $mqttTarget === null && !$hasOperator) {
            return;
        }

        $this->queue[] = [LinkEventMessage::create($event, $link, $data), $webhookTarget, $mqttTarget];
    }

    /**
     * Sends `link.ping` to a new webhook of the link at once, with a random challenge in `data.challenge`,
     *  and tells whether the endpoint answered with it (see WebhookSender::verify()). The verification is
     *  not limited and not counted against the webhook: the creation of links is limited already.
     *  The challenge is a UUID v4, 122 random bits.
     */
    public function verify(Link $link, LinkWebhook $webhook): bool
    {
        $challenge = Uuid::v4()->toRfc4122();
        $message = LinkEventMessage::create(LinkEvent::Ping, $link, ['challenge' => $challenge]);

        return $this->webhookSender->verify(WebhookTarget::fromWebhook($webhook), $message, $challenge);
    }

    /**
     * Publishes `link.ping` on a new or changed broker of the link at once, and tells whether the broker accepted
     *  the connection and acknowledged the event. MQTT has no answer channel: accepting the credentials
     *  and the publication is the proof. Not limited and not counted against the broker, like verify().
     */
    public function verifyMqtt(Link $link, LinkMqttBroker $broker): bool
    {
        $message = LinkEventMessage::create(LinkEvent::Ping, $link);

        return $this->mqttPublisher->publish(MqttTarget::fromBroker($broker), [$message]);
    }

    /**
     * Sends `link.ping` to the webhook of the link at once, whether it is enabled or not, and enables it
     *  again when the endpoint answers with a 2xx status. A failed ping does not count against the webhook.
     *
     * @return int|null Status code of the answer, null when the endpoint could not be reached.
     * @throws RateLimitExceededException When the webhook has used its events of the minute.
     */
    public function ping(Link $link, LinkWebhook $webhook): ?int
    {
        $this->guard->consume($webhook->id);

        $message = LinkEventMessage::create(LinkEvent::Ping, $link);
        $statusCode = $this->webhookSender->send(WebhookTarget::fromWebhook($webhook), $message);

        if (WebhookSender::isSuccessful($statusCode)) {
            $this->guard->recordOutcome(LinkWebhook::class, $webhook->id, $webhook->failures, true);
            $webhook->failures = 0;
        }

        return $statusCode;
    }

    /**
     * Publishes `link.ping` on the broker of the link at once, whether it is enabled or not, and enables it
     *  again when the broker acknowledges it. A failed ping does not count against the broker.
     *
     * @throws RateLimitExceededException When the broker has used its events of the minute.
     */
    public function pingMqtt(Link $link, LinkMqttBroker $broker): bool
    {
        $this->guard->consume($broker->id);

        $message = LinkEventMessage::create(LinkEvent::Ping, $link);
        $isDelivered = $this->mqttPublisher->publish(MqttTarget::fromBroker($broker), [$message]);

        if ($isDelivered) {
            $this->guard->recordOutcome(LinkMqttBroker::class, $broker->id, $broker->failures, true);
            $broker->failures = 0;
        }

        return $isDelivered;
    }

    /**
     * Sends the queued events and empties the queue, which a FrankenPHP worker keeps between requests.
     *  The webhook requests go first, then one MQTT connection per broker.
     */
    public function sendQueuedEvents(): void
    {
        $queue = $this->queue;
        $this->queue = [];
        $operatorMessages = [];
        $brokers = [];

        foreach ($queue as [$message, $webhookTarget, $mqttTarget]) {
            if ($this->hasOperatorWebhook() && self::isSubscribed($this->operatorEvents, $message->event)) {
                $this->webhookSender->send(new WebhookTarget($this->operatorUrl, $this->operatorSecret), $message);
            }

            if ($webhookTarget?->webhookId !== null) {
                $this->sendToWebhook($webhookTarget->webhookId, $webhookTarget, $message);
            }

            if (self::isSubscribed($this->mqttEvents, $message->event)) {
                $operatorMessages[] = $message;
            }

            $brokerId = $mqttTarget?->brokerId;

            if ($brokerId !== null && $this->guard->tryConsume($brokerId)) {
                $brokers[$brokerId->toRfc4122()] ??= [$brokerId, $mqttTarget, []];
                $brokers[$brokerId->toRfc4122()][2][] = $message;
            }
        }

        $this->mqttPublisher->publishToOperator($operatorMessages);
        $this->publishToBrokers($brokers);
    }
}
