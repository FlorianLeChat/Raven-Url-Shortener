<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Refusal of a change the current state of a resource forbids: a decision already taken, a request or a report
 *  already filed, a state already reached.
 *
 * @author Claude
 */
abstract class Conflict extends DomainException
{
}
