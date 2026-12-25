<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Domain\Link\Exception\DestinationRateLimited;

/**
 * Proves that a new destination of a link accepts its events before the link is saved.
 */
interface DestinationVerifier
{
    /**
     * Tells whether the webhook answered a `link.ping` carrying a random challenge with that challenge.
     * @throws DestinationRateLimited When the endpoint has used its events of the minute.
     */
    public function verify(Link $link, LinkWebhook $webhook): bool;

    /**
     * Tells whether the MQTT broker accepted the connection and acknowledged a `link.ping`.
     */
    public function verifyMqtt(Link $link, LinkMqttBroker $broker): bool;
}
