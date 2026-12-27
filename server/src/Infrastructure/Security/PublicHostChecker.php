<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\HttpFoundation\IpUtils;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;

/**
 * Finds the public address of a host the link creators typed, which must resolve to public addresses only, before the
 *  API opens a connection to it that the HTTP client does not guard, such as one to an MQTT broker.
 * A host that does not resolve is refused. The connection must go to the address returned here rather than resolve the
 *  host again: a DNS answer changed in between would lead it to the private network (see PinnedMqttClient).
 */
final readonly class PublicHostChecker
{
    public function __construct(private DNSGetRecordWrapper $dnsResolver)
    {
    }

    /**
     * Lists the addresses of the host, IPv4 first, or the host itself when it is an IP address.
     *
     * @return string[]
     */
    private function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $addresses = [];

        foreach ($this->dnsResolver->getRecords($host, DNS_A | DNS_AAAA)->getRecords() as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;

            if (is_string($address)) {
                $addresses[] = $address;
            }
        }

        usort($addresses, static fn (string $first, string $second): int
            => str_contains($first, ':') <=> str_contains($second, ':'));

        return $addresses;
    }

    /**
     * Finds the address to connect to, an IPv4 one when the host has any: a container often has no IPv6 route.
     *
     * @return string|null Null when the host does not resolve, or when one of its addresses is private.
     *
     * @author Claude
     */
    public function findPublicAddress(string $host): ?string
    {
        $addresses = $this->resolve(trim($host, '[]'));
        $privateAddresses = array_filter(
            $addresses,
            static fn (string $address): bool => IpUtils::checkIp($address, IpUtils::PRIVATE_SUBNETS)
        );

        return $privateAddresses === [] ? $addresses[0] ?? null : null;
    }
}
