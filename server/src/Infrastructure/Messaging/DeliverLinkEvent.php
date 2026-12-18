<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

/**
 * Delivery of an event of a link to a webhook (see LinkEventDeliveryHandler::deliverToWebhook()).
 */
final readonly class DeliverLinkEvent
{
    /**
     * @param WebhookTarget|null $target Webhook of the link, read again at each attempt and used as it is only once
     *  deleted; null for the one of the operator: its URL and secret are read from the settings of the instance at
     *  each attempt, so the queue never holds them.
     */
    public function __construct(
        public ?WebhookTarget $target,
        public LinkEventMessage $message
    ) {
    }
}
