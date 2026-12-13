<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Link\Port\DestinationVerifier;
use App\Domain\Instance\Exception\MqttDisabled;
use App\Domain\Instance\Exception\WebhooksDisabled;
use App\Domain\Instance\Service\InstanceSettingsService;
use App\Domain\Link\Exception\DestinationVerificationFailed;

/**
 * Makes sure the new or changed destinations of a link accept its events before the link is saved:
 *  the webhook answers the verification ping with its challenge, and the MQTT broker accepts the connection
 *  and acknowledges the ping. A link therefore cannot turn the API against someone else's address.
 * A destination whose kind the administrator closed for the instance is refused (see InstanceSettings). The
 *  administrator goes through the closed kinds and skips the verification.
 */
final readonly class DestinationCheck
{
    public function __construct(
        private DestinationVerifier $verifier,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Verifies a webhook whose secret is new and a broker that changed; the others were verified when they were set.
     * @param LinkOptions $options Options of the request, which tell whether it sets a destination.
     * @throws WebhooksDisabled|MqttDisabled When the options set a destination whose kind is closed.
     * @throws DestinationVerificationFailed When a destination failed its check, with a violation per destination.
     */
    public function check(Caller $caller, Link $link, LinkOptions $options): void
    {
        $this->instanceSettings->ensureDestinations($caller, $options);

        if ($caller->isAdmin) {
            return;
        }

        $webhook = $link->apiKey?->webhook;
        $broker = $link->apiKey?->mqttBroker;

        $isWebhookFailed = $webhook !== null && $webhook->isSecretNew && !$this->verifier->verify($link, $webhook);
        $isBrokerFailed = $broker !== null && $broker->isChanged && !$this->verifier->verifyMqtt($link, $broker);

        if ($isWebhookFailed || $isBrokerFailed) {
            throw new DestinationVerificationFailed(
                $isWebhookFailed ? $webhook->url : null,
                $isBrokerFailed ? $broker->url : null
            );
        }
    }
}
