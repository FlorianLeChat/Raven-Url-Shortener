<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Infrastructure\Deployment;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\ValueObject\WebhookPing;
use App\Domain\Link\Port\DestinationVerifier;
use Symfony\Component\Messenger\MessageBusInterface;
use App\Domain\Link\Exception\DestinationRateLimited;
use Symfony\Component\Messenger\Exception\ExceptionInterface;

/**
 * Sends the events of the links to their destinations: the webhook of the operator (`ADMIN_WEBHOOK_*`)
 *  and its MQTT broker (`ADMIN_MQTT_*`) receive every event of every link unless `ADMIN_WEBHOOK_EVENTS`
 *  or `ADMIN_MQTT_EVENTS` narrows them, and the webhook and the MQTT broker of a link receive the events
 *  its owner subscribed them to, within the limits of LinkDestinationGuard, while the administrator keeps the
 *  webhooks and the MQTT brokers of the links open for the instance (see InstanceSettings).
 * Events are queued during the request and handed to Messenger on `kernel.terminate` (see `config/services.php`),
 *  once the response is sent; the scheduled tasks hand theirs on `console.terminate`. The `worker` service delivers
 *  them (see LinkEventDeliveryHandler): a slow endpoint holds neither the visitor nor the FrankenPHP worker.
 *  The limit of a destination is consumed here, when the event happens, so the retries of a delivery never use it.
 */
final class LinkEventNotifier implements LinkEventPublisher, DestinationVerifier
{
    /**
     * @var array<int, array{LinkEventMessage, WebhookTarget|null, MqttTarget|null}> Events waiting for the end
     *  of the request, each with the webhook and the MQTT broker of its link when they receive the event.
     */
    private array $queue = [];

    /**
     * @param bool $isWebhookEnabled Whether the operator enabled its webhook (`ADMIN_WEBHOOK_ENABLED`).
     * @param string $operatorUrl `ADMIN_WEBHOOK_URL`, empty when the operator has no webhook.
     * @param string[] $operatorEvents `ADMIN_WEBHOOK_EVENTS`, empty for every event.
     * @param string[] $mqttEvents `ADMIN_MQTT_EVENTS`, empty for every event.
     * @param Deployment $deployment Deployment and version of the API, told in every event.
     */
    public function __construct(
        private readonly bool $isWebhookEnabled,
        private readonly string $operatorUrl,
        private readonly array $operatorEvents,
        private readonly array $mqttEvents,
        private readonly Deployment $deployment,
        private readonly LoggerInterface $logger,
        private readonly MqttPublisher $mqttPublisher,
        private readonly WebhookSender $webhookSender,
        private readonly LinkDestinationGuard $guard,
        private readonly MessageBusInterface $bus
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
     * Describes the event of the link as it is now, from this deployment and version of the API.
     *
     * @param array<string, mixed> $data
     */
    private function createMessage(LinkEvent $event, Link $link, array $data = []): LinkEventMessage
    {
        return LinkEventMessage::create($event, $link, $this->deployment->environment, $this->deployment->version, $data);
    }

    /**
     * Queues the delivery of the event to the webhook of a link, within its limit.
     * @throws ExceptionInterface When the queue cannot be reached.
     */
    private function dispatchToWebhook(Uuid $webhookId, WebhookTarget $target, LinkEventMessage $message): void
    {
        if (!$this->guard->tryConsume($webhookId)) {
            $this->logger->warning('Webhook {host} rate limited: {event} is dropped.', [
                'host' => $target->getHost(),
                'event' => $message->event->value
            ]);

            return;
        }

        $this->bus->dispatch(new DeliverLinkEvent($target, $message));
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

        $this->queue[] = [$this->createMessage($event, $link, $data), $webhookTarget, $mqttTarget];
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
        $message = $this->createMessage(LinkEvent::Ping, $link, ['challenge' => $challenge]);

        return $this->webhookSender->verify(WebhookTarget::fromWebhook($webhook), $message, $challenge);
    }

    /**
     * Publishes `link.ping` on a new or changed broker of the link at once, and tells whether the broker accepted
     *  the connection and acknowledged the event. MQTT has no answer channel: accepting the credentials
     *  and the publication is the proof. Not limited and not counted against the broker, like verify().
     */
    public function verifyMqtt(Link $link, LinkMqttBroker $broker): bool
    {
        $message = $this->createMessage(LinkEvent::Ping, $link);

        return $this->mqttPublisher->publish(MqttTarget::fromBroker($broker), [$message]);
    }

    /**
     * Sends `link.ping` to the webhook of the link at once, whether it is enabled or not, and enables it
     *  again when the endpoint answers with a 2xx status. A failed ping does not count against the webhook.
     * @throws DestinationRateLimited When the webhook has used its events of the minute.
     */
    public function ping(Link $link, LinkWebhook $webhook): WebhookPing
    {
        $this->guard->consume($webhook->id);

        $message = $this->createMessage(LinkEvent::Ping, $link);
        $ping = new WebhookPing($this->webhookSender->send(WebhookTarget::fromWebhook($webhook), $message));

        if ($ping->delivered) {
            $this->guard->recordOutcome(LinkWebhook::class, $webhook->id, $webhook->failures, true);
            $webhook->failures = 0;
        }

        return $ping;
    }

    /**
     * Publishes `link.ping` on the broker of the link at once, whether it is enabled or not, and enables it
     *  again when the broker acknowledges it. A failed ping does not count against the broker.
     *
     * @throws DestinationRateLimited When the broker has used its events of the minute.
     */
    public function pingMqtt(Link $link, LinkMqttBroker $broker): bool
    {
        $this->guard->consume($broker->id);

        $message = $this->createMessage(LinkEvent::Ping, $link);
        $isDelivered = $this->mqttPublisher->publish(MqttTarget::fromBroker($broker), [$message]);

        if ($isDelivered) {
            $this->guard->recordOutcome(LinkMqttBroker::class, $broker->id, $broker->failures, true);
            $broker->failures = 0;
        }

        return $isDelivered;
    }

    /**
     * Queues the delivery of the queued events and empties the queue, which a FrankenPHP worker keeps between
     *  requests: one message per event and webhook, and one per MQTT broker holding all the events of the request,
     *  published over a single connection.
     * The settings of the instance are read once, and only when an event goes to the destination of a link: the
     *  destinations of the operator ignore them.
     * @throws ExceptionInterface When the queue cannot be reached.
     */
    public function dispatchQueuedEvents(): void
    {
        $queue = $this->queue;
        $this->queue = [];
        $operatorMessages = [];
        $brokers = [];
        $hasLinkTarget = array_any($queue, static fn (array $entry): bool => $entry[1] !== null || $entry[2] !== null);
        [$isWebhookOpen, $isMqttOpen] = $hasLinkTarget ? $this->guard->getOpenDestinations() : [false, false];

        foreach ($queue as [$message, $webhookTarget, $mqttTarget]) {
            if ($this->hasOperatorWebhook() && self::isSubscribed($this->operatorEvents, $message->event)) {
                $this->bus->dispatch(new DeliverLinkEvent(null, $message));
            }

            if ($isWebhookOpen && $webhookTarget?->webhookId !== null) {
                $this->dispatchToWebhook($webhookTarget->webhookId, $webhookTarget, $message);
            }

            if ($this->mqttPublisher->isEnabled() && self::isSubscribed($this->mqttEvents, $message->event)) {
                $operatorMessages[] = $message;
            }

            $brokerId = $isMqttOpen ? $mqttTarget?->brokerId : null;

            if ($brokerId !== null && $this->guard->tryConsume($brokerId)) {
                $brokers[$brokerId->toRfc4122()] ??= [$mqttTarget, []];
                $brokers[$brokerId->toRfc4122()][1][] = $message;
            }
        }

        if ($operatorMessages !== []) {
            $this->bus->dispatch(new PublishLinkEvents(null, $operatorMessages));
        }

        foreach ($brokers as [$brokerTarget, $messages]) {
            $this->bus->dispatch(new PublishLinkEvents($brokerTarget, $messages));
        }
    }
}
