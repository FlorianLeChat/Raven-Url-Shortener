<?php

declare(strict_types=1);

namespace App\Domain\Report\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a second report of the same link from the same email address.
 */
final class DuplicateReport extends DomainException
{
    public function __construct()
    {
        parent::__construct('duplicated', translationDomain: 'report');
    }
}
