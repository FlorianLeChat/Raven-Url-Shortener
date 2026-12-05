<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Stringable;
use JsonException;
use Symfony\Component\Uid\Uuid;

/**
 * The only way into the context of a log record: every value written to the logs goes through it.
 * A secret is masked whole, at any depth, when its key names it (`password`, `secret`, `token`, `authorization`,
 *  `apiKey`, `key`, `captcha`, `cookie`...) and it holds a text or a list: a flag such as `passwordProtected`
 *  stays readable. An email address is partially masked (see PersonalDataMasker).
 *  The query string of a URL is replaced by `?***`, since webhook and target URLs may carry a token there.
 * A text is flattened on one line and cut at 4,000 characters, so a record stays one line of the log file.
 *  Binary values, such as the UUIDs Doctrine binds, are written as text: a UUID in its RFC 4122 form,
 *  anything else in hexadecimal.
 */
final class LogSanitizer
{
    /**
     * Mask written in place of a secret.
     */
    public const string MASK = '***';

    /**
     * Longest text written, in characters, before `...[truncated]`.
     */
    private const int MAX_LENGTH = 4000;

    /**
     * Key of a secret, case ignored: any key containing one of these words, or `key` alone, which is too short
     *  to be searched inside other keys.
     */
    private const string SECRET_KEY_PATTERN =
        '/password|passwd|secret|token|authorization|api[-_]?key|captcha|cookie|^key$/i';

    /**
     * The query string of a URL, after a scheme and a host.
     */
    private const string URL_QUERY_PATTERN = '/\b([a-z][a-z0-9+.\-]*:\/\/[^\s?#"\'<>]+)\?[^\s#"\'<>]*/i';

    /**
     * Any run of white space, line breaks included.
     */
    private const string WHITESPACE_PATTERN = '/\s+/u';

    /**
     * Tells whether the key of an entry names a secret.
     */
    public static function isSecretKey(string $key): bool
    {
        return preg_match(self::SECRET_KEY_PATTERN, $key) === 1;
    }

    /**
     * Sanitizes a value of any type for the context of a record: arrays entry by entry, strings through text(),
     *  scalars as they are. The key, when given, decides whether the value is a secret or an email address.
     */
    public static function value(mixed $value, int|string|null $key = null): mixed
    {
        if ($value instanceof Stringable) {
            $value = (string) $value;
        }

        $name = (string) $key;
        $isFilled = is_array($value) || is_string($value) && $value !== '';

        if ($key !== null && $isFilled && self::isSecretKey($name)) {
            return self::MASK;
        }

        if (is_array($value)) {
            $sanitized = [];

            foreach ($value as $entryKey => $entry) {
                $sanitized[$entryKey] = self::value($entry, $entryKey);
            }

            return $sanitized;
        }

        if (!is_string($value)) {
            return is_scalar($value) || $value === null ? $value : get_debug_type($value);
        }

        $isEmail = $key !== null && PersonalDataMasker::isEmailKey($name);

        return $isEmail ? PersonalDataMasker::maskEmail($value) : self::text($value);
    }

    /**
     * Sanitizes a free text: binary turned to text, email addresses masked, URL query strings hidden,
     *  white space flattened, length cut.
     */
    public static function text(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            return strlen($text) === 16 ? Uuid::fromBinary($text)->toRfc4122() : '0x' . bin2hex($text);
        }

        $text = PersonalDataMasker::maskText($text);
        $text = (string) preg_replace(self::URL_QUERY_PATTERN, '$1?' . self::MASK, $text);
        $text = trim((string) preg_replace(self::WHITESPACE_PATTERN, ' ', $text));

        if (mb_strlen($text) > self::MAX_LENGTH) {
            return mb_substr($text, 0, self::MAX_LENGTH) . '...[truncated]';
        }

        return $text;
    }

    /**
     * Sanitizes the body of a request or a response: a JSON body is decoded, sanitized as a value and encoded
     *  again on one line; any other body is sanitized as a text.
     */
    public static function body(string $body): string
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::text($body);
        }

        if (!is_array($decoded)) {
            return self::text($body);
        }

        $encoded = json_encode(self::value($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return self::text((string) $encoded);
    }
}
