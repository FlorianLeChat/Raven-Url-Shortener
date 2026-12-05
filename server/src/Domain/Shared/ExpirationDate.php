<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use Exception;
use DateTimeImmutable;

/**
 * Parses the expiration dates received by the API, those of the links and of the access keys,
 *  so an unparsable date answers a validation error rather than a server error.
 */
final class ExpirationDate
{
    /**
     * Parses a date in any format understood by DateTimeImmutable, in the default time zone.
     * An empty value means no expiration date. The message reuses the translation of the Symfony `Date` constraint.
     * @throws ValidationFailed When DateTimeImmutable does not understand the date, on the `expiresAt` field.
     */
    public static function parse(string $expiration): ?DateTimeImmutable
    {
        if ($expiration === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($expiration);
        } catch (Exception) {
            $message = new Message('This value is not a valid date.', domain: 'validators');

            throw ValidationFailed::single('expiresAt', 'INVALID_DATE_ERROR', $expiration, $message);
        }
    }
}
