<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a target URL that leads back to the shortener itself, its website or its API: a short link
 *  of a short link, or of the service, only adds a detour.
 *
 * @author Claude
 */
final class SelfReferencingUrl extends DomainException
{
    public function __construct()
    {
        parent::__construct('self_referencing_url', translationDomain: 'link');
    }
}
