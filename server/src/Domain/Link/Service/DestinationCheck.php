<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Shared\Message;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Link\Port\DestinationVerifier;
use App\Domain\Link\Port\OutboundCheckLimiter;
use App\Domain\Link\Exception\TooManyOutboundChecks;
use App\Domain\Instance\Exception\MqttDisabled;
use App\Domain\Instance\Exception\WebhooksDisabled;
use App\Domain\Instance\Service\InstanceSettingsService;
use App\Domain\Link\Exception\DestinationVerificationFailed;

/**
 * Makes sure the new or changed destinations of a link accept its events before the link is saved:
 *  the webhook answers the verification ping with its challenge, and the MQTT broker accepts the connection
 *  and acknowledges the ping. The webhook of a service such as Discord must also have an address of that service,
 *  since most of them echo no challenge (see WebhookFormat). A link therefore cannot turn the API against someone
 *  else's address.
 * A destination whose kind the administrator closed for the instance is refused (see InstanceSettings). The
 *  administrator goes through the closed kinds and skips the verification, but not the check of that address.
 */
final readonly class DestinationCheck
{
    public function __construct(
        private DestinationVerifier $verifier,
        private OutboundCheckLimiter $outboundLimiter,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Verifies a webhook whose URL or format changed and a broker that changed; the others were verified when they
     *  were set.
     * @param LinkOptions $options Options of the request, which tell whether it sets a destination.
     * @throws WebhooksDisabled|MqttDisabled When the options set a destination whose kind is closed.
     * @throws ValidationFailed When the address of the webhook is not one of its service.
     * @throws TooManyOutboundChecks When the client has used the verifications of the day.
     * @throws DestinationVerificationFailed When a destination failed its check, with a violation per destination.
     */
    public function check(Caller $caller, Link $link, LinkOptions $options): void
    {
        $this->instanceSettings->ensureDestinations($caller, $options);

        $webhook = $link->apiKey?->webhook;
        $broker = $link->apiKey?->mqttBroker;
        $isWebhookMoved = $webhook !== null && $webhook->needsVerification;

        if ($isWebhookMoved && !$webhook->format->accepts($webhook->url)) {
            $message = new Message('format_mismatch', ['%service%' => $webhook->format->label()], 'webhook');

            throw ValidationFailed::single('webhookUrl', 'WEBHOOK_FORMAT_ERROR', $webhook->url, $message);
        }

        if ($caller->isAdmin) {
            return;
        }

        $failedWebhook = null;
        $failedBrokerUrl = null;

        if ($isWebhookMoved) {
            $this->outboundLimiter->consumeDestination();
            $failedWebhook = $this->verifier->verify($link, $webhook) ? null : $webhook;
        }

        if ($broker !== null && $broker->isChanged) {
            $this->outboundLimiter->consumeDestination();
            $failedBrokerUrl = $this->verifier->verifyMqtt($link, $broker) ? null : $broker->url;
        }

        if ($failedWebhook !== null || $failedBrokerUrl !== null) {
            throw new DestinationVerificationFailed($failedWebhook, $failedBrokerUrl);
        }
    }
}
