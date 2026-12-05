<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal of a link an administrator disabled after a report.
 */
final class LinkDisabled extends LinkLocked
{
    public function __construct()
    {
        parent::__construct('disabled', translationDomain: 'link');
    }
}
