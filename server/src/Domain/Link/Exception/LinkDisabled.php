<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal of a link its owner or an administrator disabled.
 */
final class LinkDisabled extends LinkLocked
{
    public function __construct()
    {
        parent::__construct('disabled', translationDomain: 'link');
    }
}
