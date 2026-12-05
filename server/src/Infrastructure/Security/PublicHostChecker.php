<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Symfony\Component\HttpFoundation\IpUtils;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;

/**
 * Tells whether a host the link creators typed resolves to public addresses only, before the API opens
 *  a connection to it that the HTTP client does not guard, such as one to an MQTT broker.
 * A host that does not resolve is refused. The connection still resolves the host again: a DNS answer changed
 *  in between reaches the private network only through a server holding a valid certificate for that host,
 *  since those connections always verify it.
 */
final readonly class PublicHostChecker
{
    public function __construct(private DNSGetRecordWrapper $dnsResolver)
    {
    }

    /**
     * Lists the IPv4 and IPv6 addresses of the host, or the host itself when it is an IP address.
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

        return $addresses;
    }

    /**
     * Tells whether every address of the host is public.
     */
    public function isPublic(string $host): bool
    {
        $addresses = $this->resolve(trim($host, '[]'));
        $privateAddresses = array_filter(
            $addresses,
            static fn (string $address): bool => IpUtils::checkIp($address, IpUtils::PRIVATE_SUBNETS)
        );

        return $addresses !== [] && $privateAddresses === [];
    }
}
