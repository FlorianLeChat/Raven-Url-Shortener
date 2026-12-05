<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * One refused value of a ValidationFailed: the error code, the value refused and its message.
 * A violation found by the Symfony validator carries its message already translated; one the domain raises
 *  itself carries a Message, translated when it is shown.
 */
final readonly class Violation
{
    public function __construct(
        public string $code,
        public mixed $value,
        public string|Message $message
    ) {
    }
}
