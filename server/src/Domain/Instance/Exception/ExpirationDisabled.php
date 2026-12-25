<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

/**
 * Refusal of an expiration date while the administrator has closed the expiration of the links.
 *
 * @author Claude
 */
final class ExpirationDisabled extends FeatureDisabled
{
    public function __construct()
    {
        parent::__construct('expiration_disabled', translationDomain: 'instance');
    }
}
