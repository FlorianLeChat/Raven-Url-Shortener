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
use App\Domain\Link\Port\OutboundCheckLimiter;
use App\Domain\Instance\Exception\MqttDisabled;
use App\Domain\Link\Exception\MqttBrokerMissing;
use App\Domain\Instance\Exception\WebhooksDisabled;
use App\Domain\Link\Exception\TooManyOutboundChecks;
use App\Domain\Link\Exception\DestinationRateLimited;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Sends `link.ping` to the webhook or the MQTT broker of a link on behalf of its owner, so they can check
 *  their destination receives the events without visiting their link.
 * A disabled or reported link cannot be tested. The ping counts against the limit of the destination, and against the
 *  client with the verifications of the webhooks and the brokers (see OutboundCheckLimiter), except for the
 *  administrator: a link creator could otherwise have the API call one address all day long.
 * A destination closed for the instance (see InstanceSettings) cannot be tested, except by the administrator.
 */
final readonly class TestLinkDestinationService
{
    public function __construct(
        private LinkAccessGuard $accessGuard,
        private LinkEventPublisher $publisher,
        private OutboundCheckLimiter $outboundLimiter,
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
     * Counts the test against the client, unless it is the administrator.
     * @throws TooManyOutboundChecks When the client has used its checks of the day.
     *
     * @author Claude
     */
    private function countTest(Caller $caller): void
    {
        if (!$caller->isAdmin) {
            $this->outboundLimiter->consumeDestination();
        }
    }

    /**
     * Sends the ping to the webhook, and answers its outcome. A ping answered with a 2xx status enables
     *  a disabled webhook again.
     * @throws ApiKeyRequired|InvalidApiKey|LinkDisabled|LinkReported|WebhookMissing|WebhooksDisabled
     * @throws TooManyOutboundChecks When the client has used its checks of the day.
     * @throws DestinationRateLimited When the webhook has used its events or its delivery time of the minute.
     */
    public function testWebhook(Caller $caller, Link $link): WebhookPing
    {
        $this->accessGuard->checkManagement($caller, $link);
        $this->instanceSettings->ensureWebhooks($caller);

        $webhook = $this->getWebhook($link);
        $this->countTest($caller);

        return $this->publisher->ping($link, $webhook);
    }

    /**
     * Publishes the ping on the MQTT broker, and tells whether the broker acknowledged it.
     *  An acknowledged ping enables a disabled broker again.
     * @throws ApiKeyRequired|InvalidApiKey|LinkDisabled|LinkReported|MqttBrokerMissing|MqttDisabled
     * @throws TooManyOutboundChecks When the client has used its checks of the day.
     * @throws DestinationRateLimited When the broker has used its events or its delivery time of the minute.
     */
    public function testMqtt(Caller $caller, Link $link): bool
    {
        $this->accessGuard->checkManagement($caller, $link);
        $this->instanceSettings->ensureMqtt($caller);

        $broker = $this->getBroker($link);
        $this->countTest($caller);

        return $this->publisher->pingMqtt($link, $broker);
    }
}
