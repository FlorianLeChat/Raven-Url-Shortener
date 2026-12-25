<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Stringable;
use Symfony\Component\Uid\Uuid;

/**
 * The only way into the context of a log record: every value written to the logs goes through it.
 * A secret is masked whole, at any depth, when its key names it (`password`, `secret`, `token`, `authorization`,
 *  `apiKey`, `key`, `captcha`, `cookie`...) and it holds a text or a list: a flag such as `passwordProtected`
 *  stays readable. An email address is partially masked (see PersonalDataMasker).
 *  A URL is reduced to its scheme, host and port, followed by `/***` when it had more: webhook, target and broker
 *  URLs may carry a token in their path or query, and credentials in their userinfo, which is dropped.
 * The body of a patch names its field apart, `{"field": "password", "value": "..."}`: its `value` is sanitized under
 *  the name its `field` gives.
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
     * A URL: its scheme, its userinfo, its host and port, then its path, query and fragment.
     */
    private const string URL_PATTERN =
        '/\b([a-z][a-z0-9+.\-]*:\/\/)(?:[^\s\/?#@"\'<>]*@)?([^\s\/?#"\'<>]+)([\/?#][^\s"\'<>]*)?/i';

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
            $patchedField = $value['field'] ?? null;

            foreach ($value as $entryKey => $entry) {
                $isPatchValue = $entryKey === 'value' && is_string($patchedField);
                $sanitized[$entryKey] = self::value($entry, $isPatchValue ? $patchedField : $entryKey);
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
     * Sanitizes a free text: binary turned to text, URLs reduced to their host, email addresses masked,
     *  white space flattened, length cut. URLs come first, so the userinfo of a URL is not taken for an email
     *  address.
     */
    public static function text(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            return strlen($text) === 16 ? Uuid::fromBinary($text)->toRfc4122() : '0x' . bin2hex($text);
        }

        $text = (string) preg_replace_callback(self::URL_PATTERN, self::reduceUrl(...), $text);
        $text = PersonalDataMasker::maskText($text);
        $text = trim((string) preg_replace(self::WHITESPACE_PATTERN, ' ', $text));

        if (mb_strlen($text) > self::MAX_LENGTH) {
            return mb_substr($text, 0, self::MAX_LENGTH) . '...[truncated]';
        }

        return $text;
    }

    /**
     * Rewrites a URL matched by URL_PATTERN as its scheme and host, followed by the mask when it had a path,
     *  a query or a fragment beyond a bare `/`.
     *
     * @param array<int, string> $matches
     *
     * @author Claude
     */
    private static function reduceUrl(array $matches): string
    {
        $origin = $matches[1] . $matches[2];
        $rest = $matches[3] ?? '';

        return $rest === '' || $rest === '/' ? $origin . $rest : $origin . '/' . self::MASK;
    }

    /**
     * Sanitizes the body of a request or a response: a JSON body is decoded, sanitized as a value and encoded
     *  again on one line. Any other body, such as a form or malformed JSON, may hold a secret no key tells apart, so
     *  only its size is written.
     */
    public static function body(string $body): string
    {
        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            return $body === '' ? '' : sprintf('[unreadable body, %d bytes]', strlen($body));
        }

        $encoded = json_encode(self::value($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return self::text((string) $encoded);
    }
}
