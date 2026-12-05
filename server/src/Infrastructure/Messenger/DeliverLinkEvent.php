<?php

declare(strict_types=1);

namespace App\Infrastructure\Messenger;

use App\Infrastructure\Notifier\WebhookTarget;
use App\Infrastructure\Notifier\LinkEventMessage;

/**
 * Delivery of an event of a link to a webhook (see LinkEventDeliveryHandler::deliverToWebhook()).
 */
final readonly class DeliverLinkEvent
{
    /**
     * @param WebhookTarget|null $target Webhook of the link, read again at each attempt and used as it is only once
     *  deleted; null for the one of the operator: its URL and secret are read from the configuration of the worker,
     *  so the queue never holds them.
     */
    public function __construct(
        public ?WebhookTarget $target,
        public LinkEventMessage $message
    ) {
    }
}
