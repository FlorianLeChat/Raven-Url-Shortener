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

    public const string PRIVATE_HOST = 'private.example.com';

    /**
     * Answers no record for the host of the scenario, an MX record to the email checks, a private address
     *  for the private host, and a public address for any other host.
     */
    public function getRecords(string $host, int $type): DNSRecords
    {
        if ($host === self::NO_RECORD_HOST) {
            return new DNSRecords([]);
        }

        if (($type & DNS_MX) !== 0) {
            return new DNSRecords([['host' => $host, 'type' => 'MX', 'target' => 'mx.' . $host]]);
        }

        $address = $host === self::PRIVATE_HOST ? '10.0.0.1' : '93.184.216.34';

        return new DNSRecords([['host' => $host, 'type' => 'A', 'ip' => $address]]);
    }
}
