<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\ValueObject;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\ValueObject\ShortenerAddress;

/**
 * Tests of ShortenerAddress.
 *
 * @author Claude
 */
final class ShortenerAddressTest extends TestCase
{
    public function testCoversOnlyThePagesUnderTheAddress(): void
    {
        self::assertNull(ShortenerAddress::fromUrl(''));

        $address = ShortenerAddress::fromUrl('https://raven.example.org/shortener/');

        self::assertNotNull($address);
        self::assertTrue($address->covers('https://raven.example.org/shortener'));
        self::assertTrue($address->covers('http://WWW.Raven.Example.org.:8080/Shortener/redirect/abc?x=1'));
        self::assertFalse($address->covers('https://raven.example.org/shorteners'));
        self::assertFalse($address->covers('https://raven.example.org/'));
        self::assertFalse($address->covers('https://other.example.org/shortener'));
        self::assertFalse($address->covers('not an address'));
    }
}
