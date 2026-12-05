<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Random\RandomException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Opaque identifier of a request, drawn by the API for each request (an identifier sent by the client is ignored).
 *  It is returned in the `X-RVN-Request-Id` header and the `requestId` field of the error bodies, and added
 *  to every log record of the request: a search on it finds the request, its SQL statements and its exception.
 * It lives in a request attribute rather than in a service, since a FrankenPHP worker keeps its services
 *  from one request to the next.
 */
final class RequestIdentifier
{
    public const string ATTRIBUTE = '_request_id';
    public const string HEADER = 'X-RVN-Request-Id';

    /**
     * Random bytes of an identifier, written as twice as many hexadecimal characters.
     */
    private const int LENGTH = 12;

    /**
     * Draws a new identifier: 24 hexadecimal characters.
     * @throws RandomException When the system has no source of randomness, which a running server always has.
     */
    public static function generate(): string
    {
        return bin2hex(random_bytes(self::LENGTH));
    }

    /**
     * Reads the identifier of the request, null before RequestLogSubscriber has drawn it.
     */
    public static function fromRequest(Request $request): ?string
    {
        $identifier = $request->attributes->get(self::ATTRIBUTE);

        return is_string($identifier) ? $identifier : null;
    }
}
