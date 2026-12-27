<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal to enable again or delete a link an administrator disabled, directly or by accepting one of its reports: only
 *  an administrator can do either.
 *
 * @author Claude
 */
final class LinkDisabledByAdmin extends LinkLocked
{
    public function __construct()
    {
        parent::__construct('disabled_by_admin', translationDomain: 'link');
    }
}
