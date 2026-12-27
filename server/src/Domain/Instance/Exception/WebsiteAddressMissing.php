<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

/**
 * Refusal to draw a short link while the administrator has not set the address of the website.
 *
 * @author Claude
 */
final class WebsiteAddressMissing extends FeatureDisabled
{
    public function __construct()
    {
        parent::__construct('website_address_missing', translationDomain: 'instance');
    }
}
