<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal to enable again or delete a link an administrator disabled by accepting one of its reports: only the
 *  administrator can do either.
 *
 * @author Claude
 */
final class LinkDisabledAfterReview extends LinkLocked
{
    public function __construct()
    {
        parent::__construct('disabled_after_review', translationDomain: 'link');
    }
}
