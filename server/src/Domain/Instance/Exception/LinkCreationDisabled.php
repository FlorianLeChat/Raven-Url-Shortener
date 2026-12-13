<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

/**
 * Refusal of a request while the administrator has closed the creation of links.
 *
 * @author Claude
 */
final class LinkCreationDisabled extends FeatureDisabled
{
    public function __construct()
    {
        parent::__construct('link_creation_disabled', translationDomain: 'instance');
    }
}
