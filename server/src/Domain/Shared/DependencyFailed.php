<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Failure of a system the instance relies on, such as its cache or its mail server, rather than the refusal of what the
 *  caller asked.
 *
 * @author Claude
 */
abstract class DependencyFailed extends DomainException
{
}
