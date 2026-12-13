<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

/**
 * Refusal of a request while the administrator has closed the webhooks of the links.
 *
 * @author Claude
 */
final class WebhooksDisabled extends FeatureDisabled
{
    public function __construct()
    {
        parent::__construct('webhooks_disabled', translationDomain: 'instance');
    }
}
