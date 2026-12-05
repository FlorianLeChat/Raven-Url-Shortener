<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a webhook test on a link without webhook.
 */
final class WebhookMissing extends DomainException
{
    public function __construct()
    {
        parent::__construct('missing', translationDomain: 'webhook');
    }
}
