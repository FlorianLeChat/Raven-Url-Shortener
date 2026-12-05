<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal of a link whose report still waits for an administrator.
 */
final class LinkReported extends LinkLocked
{
    public function __construct()
    {
        parent::__construct('reported', translationDomain: 'link');
    }
}
