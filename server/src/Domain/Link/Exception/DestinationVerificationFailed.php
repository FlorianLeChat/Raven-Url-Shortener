<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Message;
use App\Domain\Shared\Violation;
use App\Domain\Shared\ValidationFailed;

/**
 * Refusal of a new or changed webhook or MQTT broker that failed its verification, one violation per destination.
 */
final class DestinationVerificationFailed extends ValidationFailed
{
    /**
     * @param string|null $webhookUrl URL of the webhook that failed, null when it passed or was not checked.
     * @param string|null $mqttUrl URL of the MQTT broker that failed, null when it passed or was not checked.
     */
    public function __construct(?string $webhookUrl, ?string $mqttUrl)
    {
        $violations = [];

        if ($webhookUrl !== null) {
            $violations['webhookUrl'] = [new Violation(
                'WEBHOOK_VERIFICATION_ERROR',
                $webhookUrl,
                new Message('verification_failed', domain: 'webhook')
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
