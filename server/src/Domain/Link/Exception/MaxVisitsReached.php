<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a link that has run out of visits.
 */
final class MaxVisitsReached extends DomainException
{
    public function __construct()
    {
        parent::__construct('max_visits_reached', translationDomain: 'link');
    }
}
