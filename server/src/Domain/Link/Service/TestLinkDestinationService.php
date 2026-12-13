<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Domain\Link\Exception\LinkDisabled;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\ValueObject\WebhookPing;
use App\Domain\Link\Exception\ApiKeyRequired;
use App\Domain\Link\Exception\WebhookMissing;
use App\Domain\Instance\Exception\MqttDisabled;
use App\Domain\Link\Exception\MqttBrokerMissing;
use App\Domain\Instance\Exception\WebhooksDisabled;
use App\Domain\Link\Exception\DestinationRateLimited;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Sends `link.ping` to the webhook or the MQTT broker of a link on behalf of its owner, so they can check
 *  their destination receives the events without visiting their link.
 * A disabled or reported link cannot be tested. The ping counts against the limit of the destination.
 * A destination closed for the instance (see InstanceSettings) cannot be tested, except by the administrator.
 */
final readonly class TestLinkDestinationService
{
    public function __construct(
        private LinkAccessGuard $accessGuard,
        private LinkEventPublisher $publisher,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * @throws WebhookMissing When the link has no webhook.
     */
    private function getWebhook(Link $link): LinkWebhook
    {
        $webhook = $link->apiKey?->webhook;

        if ($webhook === null) {
            throw new WebhookMissing();
        }

        return $webhook;
    }

    /**
     * @throws MqttBrokerMissing When the link has no MQTT broker.
     */
    private function getBroker(Link $link): LinkMqttBroker
    {
        $broker = $link->apiKey?->mqttBroker;

        if ($broker === null) {
            throw new MqttBrokerMissing();
        }

        return $broker;
    }

    /**
     * Sends the ping to the webhook, and answers its outcome. A ping answered with a 2xx status enables
     *  a disabled webhook again.
     * @throws ApiKeyRequired|InvalidApiKey|LinkDisabled|LinkReported|WebhookMissing|WebhooksDisabled
     * @throws DestinationRateLimited When the webhook has used its events of the minute.
     */
    public function testWebhook(Caller $caller, Link $link): WebhookPing
    {
        $this->accessGuard->checkManagement($caller, $link);
        $this->instanceSettings->ensureWebhooks($caller);

        return $this->publisher->ping($link, $this->getWebhook($link));
    }

    /**
     * Publishes the ping on the MQTT broker, and tells whether the broker acknowledged it.
     *  An acknowledged ping enables a disabled broker again.
     * @throws ApiKeyRequired|InvalidApiKey|LinkDisabled|LinkReported|MqttBrokerMissing|MqttDisabled
     * @throws DestinationRateLimited When the broker has used its events of the minute.
     */
    public function testMqtt(Caller $caller, Link $link): bool
    {
        $this->accessGuard->checkManagement($caller, $link);
        $this->instanceSettings->ensureMqtt($caller);

        return $this->publisher->pingMqtt($link, $this->getBroker($link));
    }
}
