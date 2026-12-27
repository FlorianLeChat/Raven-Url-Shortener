<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use Egulias\EmailValidator\Validation\DNSRecords;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;

/**
 * Mocked DNS lookups of the test environment: they replace the checks of the email address
 *  domains and of the MQTT broker hosts, so the tests never reach the network.
 */
final class DnsRecordResolver extends DNSGetRecordWrapper
{
    public const string NO_RECORD_HOST = 'no-record.com';

    /**
     * Domain without a mail server nor an IPv4 address, whose IPv6 address may still receive mail.
     *
     * @author Claude
     */
    public const string IPV6_HOST = 'ipv6-only.com';

    /**
     * Domain refusing every mail, by a "null MX" record.
     *
     * @author Claude
     */
    public const string NULL_MX_HOST = 'null-mx.com';

    /**
     * Domain whose DNS servers do not answer.
     *
     * @author Claude
     */
    public const string FAILING_HOST = 'failing-dns.com';

    public const string PRIVATE_HOST = 'private.example.com';

    /**
     * Answers the records of the hosts of the scenarios, an MX record to the email checks, a private address
     *  for the private host, and a public address for any other host.
     */
    public function getRecords(string $host, int $type): DNSRecords
    {
        if ($host === self::FAILING_HOST) {
            return new DNSRecords([], true);
        }

        if ($host === self::IPV6_HOST && $type === DNS_AAAA) {
            return new DNSRecords([['host' => $host, 'type' => 'AAAA', 'ipv6' => '2606:2800:220:1::1']]);
        }

        if (in_array($host, [self::NO_RECORD_HOST, self::IPV6_HOST], true)) {
            return new DNSRecords([]);
        }

        if (($type & DNS_MX) !== 0) {
            $target = $host === self::NULL_MX_HOST ? '.' : 'mx.' . $host;

            return new DNSRecords([['host' => $host, 'type' => 'MX', 'target' => $target]]);
        }

        $address = $host === self::PRIVATE_HOST ? '10.0.0.1' : '93.184.216.34';

        return new DNSRecords([['host' => $host, 'type' => 'A', 'ip' => $address]]);
    }
}
