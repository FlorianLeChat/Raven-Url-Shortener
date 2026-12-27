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
 * Sends the events of the links to their destinations: the webhook and the MQTT broker of the operator, settings of
 *  the instance (see OperatorWebhookSettings and OperatorMqttSettings), receive every event of every link unless
 *  their settings narrow them, and the webhook and the MQTT broker of a link receive the events
 *  its owner subscribed them to, within the limits of LinkDestinationGuard, while the administrator keeps the
 *  webhooks and the MQTT brokers of the links open for the instance (see InstanceSettings).
 * Events are queued during the request and handed to Messenger on `kernel.terminate` (see `config/services.php`),
 *  once the response is sent; the commands hand theirs on `console.terminate`, and the notices and the cleanup
 *  of the links after each batch, so the queue never holds more than one. The `worker` service delivers them (see
 *  LinkEventDeliveryHandler): a slow endpoint holds neither the visitor nor the FrankenPHP worker.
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
     * @param Deployment $deployment Deployment and version of the API, told in every event.
     */
    public function __construct(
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
    private function dispatchToWebhook(WebhookTarget $target, LinkEventMessage $message): void
    {
        try {
            $this->guard->consumeWebhook($target);
        } catch (DestinationRateLimited) {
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

        $settings = $this->guard->getSettings();
        $hasOperator = $settings->operatorWebhook->isActive() || $settings->operatorMqtt->isActive();

        if ($webhookTarget === null && $mqttTarget === null && !$hasOperator) {
            return;
        }

        $this->queue[] = [$this->createMessage($event, $link, $data), $webhookTarget, $mqttTarget];
    }

    /**
     * Sends `link.ping` to a new webhook of the link at once, with a random challenge in `data.challenge`,
     *  and tells whether the endpoint answered with it (see WebhookSender::verify()). The verification
     *  uses an event of the endpoint, which may belong to someone else, but a failed one does not count against the
     *  webhook.
     *  The challenge is a UUID v4, 122 random bits, that a webhook of a service only answers with when the service
     *  can (see WebhookSender::isVerified()).
     * @throws DestinationRateLimited When the endpoint has used its events of the minute.
     */
    public function verify(Link $link, LinkWebhook $webhook): bool
    {
        $target = WebhookTarget::fromWebhook($webhook);
        $this->guard->consumeWebhook($target);

        $challenge = Uuid::v4()->toRfc4122();
        $message = $this->createMessage(LinkEvent::Ping, $link, ['challenge' => $challenge]);

        return $this->webhookSender->verify($target, $message, $challenge);
    }

    /**
     * Publishes `link.ping` on a new or changed broker of the link at once, and tells whether the broker accepted
     *  the connection and acknowledged the event. MQTT has no answer channel: accepting the credentials
     *  and the publication is the proof. Not limited, and not counted against the broker.
     */
    public function verifyMqtt(Link $link, LinkMqttBroker $broker): bool
    {
        $message = $this->createMessage(LinkEvent::Ping, $link);

        return $this->mqttPublisher->publish(MqttTarget::fromBroker($broker), [$message]);
    }

    /**
     * Sends `link.ping` to the webhook of the link at once, whether it is enabled or not, and enables it
     *  again when the endpoint answers with a 2xx status. A failed ping does not count against the webhook, but its
     *  duration is spent from the delivery time of the webhook, as any delivery.
     * @throws DestinationRateLimited When the webhook has used its events or its delivery time of the minute.
     */
    public function ping(Link $link, LinkWebhook $webhook): WebhookPing
    {
        $target = WebhookTarget::fromWebhook($webhook);
        $this->guard->consumeWebhook($target);

        $message = $this->createMessage(LinkEvent::Ping, $link);
        $send = fn (): ?int => $this->webhookSender->send($target, $message);
        $ping = new WebhookPing($this->guard->runTest($webhook->id, $send));

        if ($ping->delivered) {
            $this->guard->recordOutcome(LinkWebhook::class, $webhook->id, $webhook->failures, true);
            $webhook->failures = 0;
        }

        return $ping;
    }

    /**
     * Publishes `link.ping` on the broker of the link at once, whether it is enabled or not, and enables it
     *  again when the broker acknowledges it. A failed ping does not count against the broker, but its duration is
     *  spent from the delivery time of the broker, as any delivery.
     *
     * @throws DestinationRateLimited When the broker has used its events or its delivery time of the minute.
     */
    public function pingMqtt(Link $link, LinkMqttBroker $broker): bool
    {
        $this->guard->consume($broker->id);

        $message = $this->createMessage(LinkEvent::Ping, $link);
        $publish = fn (): bool => $this->mqttPublisher->publish(MqttTarget::fromBroker($broker), [$message]);
        $isDelivered = $this->guard->runTest($broker->id, $publish);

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
     * The settings of the instance are read once, and only when events are queued: they tell which destinations of
     *  the operator receive the events, and whether the destinations of the links are open.
     * @throws ExceptionInterface When the queue cannot be reached.
     */
    public function dispatchQueuedEvents(): void
    {
        $queue = $this->queue;
        $this->queue = [];

        if ($queue === []) {
            return;
        }

        $settings = $this->guard->getSettings();
        $operatorWebhook = $settings->operatorWebhook;
        $operatorMqtt = $settings->operatorMqtt;
        $operatorMessages = [];
        $brokers = [];

        foreach ($queue as [$message, $webhookTarget, $mqttTarget]) {
            if ($operatorWebhook->isActive() && self::isSubscribed($operatorWebhook->events, $message->event)) {
                $this->bus->dispatch(new DeliverLinkEvent(null, $message));
            }

            if ($settings->webhooks && $webhookTarget?->webhookId !== null) {
                $this->dispatchToWebhook($webhookTarget, $message);
            }

            if ($operatorMqtt->isActive() && self::isSubscribed($operatorMqtt->events, $message->event)) {
                $operatorMessages[] = $message;
            }

            $brokerId = $settings->mqtt ? $mqttTarget?->brokerId : null;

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
