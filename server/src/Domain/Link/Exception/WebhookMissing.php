<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal of a webhook test on a link without webhook.
 */
final class WebhookMissing extends LinkOptionMissing
{
    public function __construct()
    {
        parent::__construct('missing', translationDomain: 'webhook');
    }
}
