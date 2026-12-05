<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

/**
 * Partially masks the personal data the API stores, which are the email addresses of the reporters: the log keeps
 *  enough of an address to tell two reporters apart, never the whole address.
 */
final class PersonalDataMasker
{
    /**
     * An email address inside any text.
     */
    private const string EMAIL_PATTERN = '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i';

    /**
     * Key of a context entry holding an email address, such as `email` or `reporterEmail`.
     */
    private const string EMAIL_KEY_PATTERN = '/e-?mail/i';

    /**
     * Characters kept at each end of the local part of a long address.
     */
    private const int KEPT_CHARACTERS = 4;

    /**
     * Tells whether the key of a context entry names an email address.
     */
    public static function isEmailKey(string $key): bool
    {
        return preg_match(self::EMAIL_KEY_PATTERN, $key) === 1;
    }

    /**
     * Masks the middle of the local part: `johndoe.reporter@domain.com` becomes `john******rter@domain.com`.
     *  A local part too short to keep both ends keeps its first character only.
     */
    public static function maskEmail(string $email): string
    {
        $separator = strrpos($email, '@');

        if ($separator === false) {
            return '***';
        }

        $local = substr($email, 0, $separator);
        $domain = substr($email, $separator);
        $isLong = strlen($local) > self::KEPT_CHARACTERS * 2;

        $masked = $isLong
            ? substr($local, 0, self::KEPT_CHARACTERS) . '******' . substr($local, -self::KEPT_CHARACTERS)
            : substr($local, 0, 1) . '***';

        return $masked . $domain;
    }

    /**
     * Masks every email address found in the text.
     */
    public static function maskText(string $text): string
    {
        return (string) preg_replace_callback(
            self::EMAIL_PATTERN,
            static fn (array $matches): string => self::maskEmail($matches[0]),
            $text
        );
    }
}
