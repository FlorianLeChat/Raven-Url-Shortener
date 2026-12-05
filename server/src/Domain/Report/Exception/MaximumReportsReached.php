<?php

declare(strict_types=1);

namespace App\Domain\Report\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a report of a link that already has the maximum number of pending reports.
 */
final class MaximumReportsReached extends DomainException
{
    /**
     * @param int $maximum Pending reports a link can have.
     */
    public function __construct(int $maximum)
    {
        parent::__construct('maximum_reached', ['%max%' => $maximum], 'report');
    }
}
