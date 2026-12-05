<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a link whose expiration date has passed.
 */
final class LinkExpired extends DomainException
{
    public function __construct()
    {
        parent::__construct('expired', translationDomain: 'link');
    }
}
