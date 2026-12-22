<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Message;
use App\Domain\Shared\Violation;
use App\Domain\Link\Entity\LinkWebhook;
use App\Domain\Link\Enum\WebhookFormat;
use App\Domain\Shared\ValidationFailed;

/**
 * Refusal of a new or changed webhook or MQTT broker that failed its verification, one violation per destination.
 */
final class DestinationVerificationFailed extends ValidationFailed
{
    /**
     * @param LinkWebhook|null $webhook Webhook that failed, null when it passed or was not checked.
     * @param string|null $mqttUrl URL of the MQTT broker that failed, null when it passed or was not checked.
     */
    public function __construct(?LinkWebhook $webhook, ?string $mqttUrl)
    {
        $violations = [];

        if ($webhook !== null) {
            $isGeneric = $webhook->format === WebhookFormat::Generic;
            $violations['webhookUrl'] = [new Violation(
                'WEBHOOK_VERIFICATION_ERROR',
                $webhook->url,
                new Message(
                    $isGeneric ? 'verification_failed' : 'service_verification_failed',
                    ['%service%' => $webhook->format->label()],
                    'webhook'
                )
            )];
        }

        if ($mqttUrl !== null) {
            $violations['mqttUrl'] = [new Violation(
                'MQTT_VERIFICATION_ERROR',
                $mqttUrl,
                new Message('mqtt_verification_failed', domain: 'webhook')
            )];
        }

        parent::__construct($violations);
    }
}
