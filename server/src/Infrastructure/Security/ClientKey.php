<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;

/**
 * Key of a client in the rate limiters: its full IPv4 address, or the /64 prefix of its IPv6 address.
 *  An internet provider hands a whole /64 to a single subscriber, who could otherwise draw a new address
 *  for each request and never reach the limit. Some hand up to a /48, so 65,536 of these prefixes: a limit that must
 *  hold against them counts the block too (see blockFromRequest()).
 */
final class ClientKey
{
    /**
     * Number of bytes of an IPv6 address zeroed from the end: the 8 bytes after the /64 prefix.
     */
    private const int IPV6_HOST_BYTES = 8;

    /**
     * Number of bytes of an IPv6 address zeroed from the end for its block: the 10 bytes after the /48 prefix.
     *
     * @author Claude
     */
    private const int IPV6_BLOCK_HOST_BYTES = 10;

    /**
     * Address of the client of the request with the end of an IPv6 one zeroed, `127.0.0.1` when the request comes from
     *  no address, as in a command.
     *
     * @author Claude
     */
    private static function trimAddress(Request $request, int $ipv6Bytes): string
    {
        return IpUtils::anonymize($request->getClientIp() ?? '127.0.0.1', 0, $ipv6Bytes);
    }

    /**
     * Key of the client of the request.
     */
    public static function fromRequest(Request $request): string
    {
        return self::trimAddress($request, self::IPV6_HOST_BYTES);
    }

    /**
     * Key of the block of the client of the request: the /48 prefix of its IPv6 address, or its full IPv4 address,
     *  which is its own block.
     *
     * @author Claude
     */
    public static function blockFromRequest(Request $request): string
    {
        return self::trimAddress($request, self::IPV6_BLOCK_HOST_BYTES);
    }
}
