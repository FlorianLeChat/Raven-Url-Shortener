<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use Egulias\EmailValidator\Validation\DNSRecords;
use App\Infrastructure\Security\PublicHostChecker;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;

/**
 * Tests of PublicHostChecker with the DNS answers of each scenario.
 *
 * @author Claude
 */
final class PublicHostCheckerTest extends TestCase
{
    /**
     * Finds the address of a host whose DNS lookup answers the addresses.
     *
     * @param string[] $addresses
     */
    private function findAddress(array $addresses, string $host = 'broker.example.com'): ?string
    {
        $resolver = $this->createStub(DNSGetRecordWrapper::class);
        $resolver->method('getRecords')->willReturn(new DNSRecords(array_map(
            static fn (string $address): array => [str_contains($address, ':') ? 'ipv6' : 'ip' => $address],
            $addresses
        )));

        return new PublicHostChecker($resolver)->findPublicAddress($host);
    }

    public function testFindPublicAddress(): void
    {
        self::assertSame('93.184.216.34', $this->findAddress(['2606:2800:220:1::1', '93.184.216.34']));
        self::assertSame('2606:2800:220:1::1', $this->findAddress(['2606:2800:220:1::1']));
        self::assertSame('2606:2800:220:1::1', $this->findAddress([], '[2606:2800:220:1::1]'));
        self::assertNull($this->findAddress(['93.184.216.34', '10.0.0.1']));
        self::assertNull($this->findAddress([]));
    }
}
