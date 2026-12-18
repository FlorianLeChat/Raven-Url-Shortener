<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a link that has reached the end of its life, by its date or by its visits: it will never redirect again.
 *
 * @author Claude
 */
abstract class LinkGone extends DomainException
{
}
