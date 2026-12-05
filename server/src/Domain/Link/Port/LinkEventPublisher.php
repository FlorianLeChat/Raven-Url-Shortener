<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Domain\Link\ValueObject\WebhookPing;
use App\Domain\Link\Exception\DestinationRateLimited;

/**
 * Sends the events of the links to the destinations of the operator and of each link.
 */
interface LinkEventPublisher
{
    /**
     * Queues the event of the link, described as the link is now, for delivery once the request ends.
     *
     * @param array<string, mixed> $data Details of the event.
     */
    public function notify(LinkEvent $event, Link $link, array $data = []): void;

    /**
     * Sends `link.ping` to the webhook of the link at once, whether it is enabled or not, and enables it again
     *  when the endpoint answers with a 2xx status.
     * @throws DestinationRateLimited When the webhook has used its events of the minute.
     */
    public function ping(Link $link, LinkWebhook $webhook): WebhookPing;

    /**
     * Publishes `link.ping` on the broker of the link at once, whether it is enabled or not, tells whether
     *  the broker acknowledged it, and enables it again when it did.
     * @throws DestinationRateLimited When the broker has used its events of the minute.
     */
    public function pingMqtt(Link $link, LinkMqttBroker $broker): bool;
}
