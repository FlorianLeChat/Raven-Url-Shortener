<?php

declare(strict_types=1);

namespace App\Domain\Report\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a review of a report an administrator has already closed.
 */
final class ReportAlreadyReviewed extends DomainException
{
    public function __construct()
    {
        parent::__construct('already_reviewed', translationDomain: 'report');
    }
}
