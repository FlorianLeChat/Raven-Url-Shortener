<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Stringable;
use Symfony\Component\Uid\Uuid;
use App\Domain\Instance\Enum\LogMasking;

/**
 * The only way into the context of a log record: every value written to the logs goes through it.
 * A secret is masked whole, at any depth, when its key names it (`password`, `secret`, `token`, `authorization`,
 *  `apiKey`, `key`, `captcha`, `cookie`...) and it holds a text or a list: a flag such as `passwordProtected`
 *  stays readable. An email address is partially masked (see PersonalDataMasker).
 *  A URL is reduced to its scheme, host and port, followed by `/***` when it had more: webhook, target and broker
 *  URLs may carry a token in their path or query, and credentials in their userinfo, which is dropped.
 * The body of a patch names its field apart, `{"field": "password", "value": "..."}`: its `value` is sanitized under
 *  the name its `field` gives.
 * A text holding JSON, such as the result of a tool (see McpToolCaller), is sanitized as the value it encodes.
 * A text is flattened on one line and cut at 4,000 characters, so a record stays one line of the log file.
 * The administrator may keep the email addresses in clear, then the addresses that fill a whole value (see LogMasking).
 *  A webhook or a broker, and the parameters of an SQL statement, whose table is unknown here, never show more than
 *  their host. An address in clear still loses its userinfo, its fragment and the secrets of its query.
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
     * A value that is a URL and nothing else.
     *
     * @author Claude
     */
    private const string WHOLE_URL_PATTERN = '/^[a-z][a-z0-9+.\-]*:\/\/\S+$/i';

    /**
     * Key of an entry whose URLs may carry a secret in their path, at any depth: a webhook, a broker, or the parameters
     *  of an SQL statement.
     *
     * @author Claude
     */
    private const string HOST_ONLY_KEY_PATTERN = '/webhook|mqtt|broker|^params$/i';

    /**
     * Key of a body already sanitized by body(), whose URLs are left as it wrote them.
     *
     * @author Claude
     */
    private const string BODY_KEY = 'body';

    /**
     * Parameter of a query: its separator and its name, then its value.
     *
     * @author Claude
     */
    private const string PARAMETER_PATTERN = '/([?&]([^=&]+)=)[^&]*/';

    /**
     * Start of a text that may be a JSON object or list.
     *
     * @author Claude
     */
    private const string JSON_PATTERN = '/^\s*[{\[]/';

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
     *  scalars as they are. The key, when given, decides whether the value is a secret, an email address or an address
     *  reduced to its host.
     *
     * @param LogMasking $masking What the logs hide, besides the secrets.
     * @param bool $isHostOnly Whether the URLs keep their host only, whatever the masking, as in an entry holding this one.
     */
    public static function value(
        mixed $value,
        int|string|null $key = null,
        LogMasking $masking = LogMasking::Full,
        bool $isHostOnly = false
    ): mixed {
        if ($value instanceof Stringable) {
            $value = (string) $value;
        }

        $name = (string) $key;
        $isFilled = is_array($value) || is_string($value) && $value !== '';

        if ($key !== null && $isFilled && self::isSecretKey($name)) {
            return self::MASK;
        }

        $isHostOnly = $isHostOnly || preg_match(self::HOST_ONLY_KEY_PATTERN, $name) === 1;

        if (is_array($value)) {
            $sanitized = [];
            $patchedField = $value['field'] ?? null;

            foreach ($value as $entryKey => $entry) {
                $isPatchValue = $entryKey === 'value' && is_string($patchedField);
                $sanitized[$entryKey] = self::value(
                    $entry,
                    $isPatchValue ? $patchedField : $entryKey,
                    $masking,
                    $isHostOnly
                );
            }

            return $sanitized;
        }

        if (!is_string($value)) {
            return is_scalar($value) || $value === null ? $value : get_debug_type($value);
        }

        if ($masking === LogMasking::Full && $key !== null && PersonalDataMasker::isEmailKey($name)) {
            return PersonalDataMasker::maskEmail($value);
        }

        if ($name !== self::BODY_KEY && preg_match(self::JSON_PATTERN, $value) === 1 && json_validate($value)) {
            return self::json(json_decode($value, true), $masking, $isHostOnly);
        }

        $isAddress = $name === self::BODY_KEY || preg_match(self::WHOLE_URL_PATTERN, $value) === 1;

        return self::clean($value, $masking, $masking === LogMasking::None && !$isHostOnly && $isAddress);
    }

    /**
     * Sanitizes a free text: binary turned to text, URLs reduced to their host, email addresses masked,
     *  white space flattened, length cut. URLs come first, so the userinfo of a URL is not taken for an email
     *  address.
     *
     * @param LogMasking $masking What the logs hide: a URL inside a text keeps its host only, whatever the choice.
     */
    public static function text(string $text, LogMasking $masking = LogMasking::Full): string
    {
        return self::clean($text, $masking, false);
    }

    /**
     * Cleans a text (see text()), its URLs in clear or reduced to their host.
     *
     * @author Claude
     */
    private static function clean(string $text, LogMasking $masking, bool $keepsUrls): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            return strlen($text) === 16 ? Uuid::fromBinary($text)->toRfc4122() : '0x' . bin2hex($text);
        }

        $rewriteUrl = $keepsUrls ? self::cleanUrl(...) : self::reduceUrl(...);
        $text = (string) preg_replace_callback(self::URL_PATTERN, $rewriteUrl, $text);
        $text = $masking === LogMasking::Full ? PersonalDataMasker::maskText($text) : $text;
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
     * Rewrites a URL matched by URL_PATTERN with its path and its query, without its userinfo. The secrets of its query
     *  and its fragment, which no server needs, are masked.
     *
     * @param array<int, string> $matches
     *
     * @author Claude
     */
    private static function cleanUrl(array $matches): string
    {
        [$address, $fragment] = explode('#', $matches[3] ?? '', 2) + [1 => ''];

        $address = (string) preg_replace_callback(
            self::PARAMETER_PATTERN,
            static fn (array $parameter): string => self::isSecretKey(rawurldecode($parameter[2]))
                ? $parameter[1] . self::MASK
                : $parameter[0],
            $address
        );

        return $matches[1] . $matches[2] . $address . ($fragment === '' ? '' : '#' . self::MASK);
    }

    /**
     * Sanitizes the body of a request or a response: a JSON body is decoded, sanitized as a value and encoded
     *  again on one line. Any other body, such as a form or malformed JSON, may hold a secret no key tells apart, so
     *  only its size is written.
     */
    public static function body(string $body, LogMasking $masking = LogMasking::Full): string
    {
        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            return $body === '' ? '' : sprintf('[unreadable body, %d bytes]', strlen($body));
        }

        return self::json($decoded, $masking);
    }

    /**
     * Sanitizes decoded JSON as a value and encodes it again on one line.
     *
     * @author Claude
     */
    private static function json(mixed $decoded, LogMasking $masking, bool $isHostOnly = false): string
    {
        $sanitized = self::value($decoded, masking: $masking, isHostOnly: $isHostOnly);
        $encoded = json_encode($sanitized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return self::clean((string) $encoded, $masking, $masking === LogMasking::None && !$isHostOnly);
    }
}
