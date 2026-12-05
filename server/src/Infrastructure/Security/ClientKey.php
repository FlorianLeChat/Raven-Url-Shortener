<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;

/**
 * Key of a client in the rate limiters: its full IPv4 address, or the /64 prefix of its IPv6 address.
 *  An internet provider hands a whole /64 to a single subscriber, who could otherwise draw a new address
 *  for each request and never reach the limit.
 */
final class ClientKey
{
    /**
     * Number of bytes of an IPv6 address zeroed from the end: the 8 bytes after the /64 prefix.
     */
    private const int IPV6_HOST_BYTES = 8;

    /**
     * Key of the client of the request, `127.0.0.1` when the request comes from no address, as in a command.
     */
    public static function fromRequest(Request $request): string
    {
        return IpUtils::anonymize($request->getClientIp() ?? '127.0.0.1', 0, self::IPV6_HOST_BYTES);
    }
}
