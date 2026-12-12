<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\TrustedDomains;

/**
 * Tests of TrustedDomains.
 *
 * @author Florian Trayon
 */
final class TrustedDomainsTest extends TestCase
{
    private const array TRUSTED_MAIN_DOMAINS = [
        'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://www.google.com/search?q=example',
        'https://www.facebook.com/user',
        'https://www.twitter.com/user/status/1234567890',
        'https://www.instagram.com/p/1234567890/',
    ];

    private const array TRUSTED_SUB_DOMAINS = [
        'https://subdomain.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://subdomain.google.com/search?q=example',
        'https://subdomain.facebook.com/user',
        'https://subdomain.twitter.com/user/status/1234567890',
        'https://subdomain.instagram.com/p/1234567890/',
    ];

    private const array TRUSTED_PORT_DOMAINS = [
        'https://www.youtube.com:443/watch?v=dQw4w9WgXcQ',
        'https://www.google.com:443/search?q=example',
        'https://www.facebook.com:443/user',
        'https://www.twitter.com:443/user/status/1234567890',
        'https://www.instagram.com:443/p/1234567890/',
    ];

    private const array UNTRUSTED_DOMAINS = [
        'https://www.untrusted-youtube.com/watch?v=dQw4w9WgXcQ',
        'https://www.untrusted-google.com/search?q=example',
        'https://www.untrusted-facebook.com/user',
        'https://www.untrusted-twitter.com/user/status/1234567890',
        'https://www.untrusted-instagram.com/p/1234567890/'
    ];

    public function testTrustedMainDomains(): void
    {
        foreach (self::TRUSTED_MAIN_DOMAINS as $url) {
            self::assertTrue(TrustedDomains::isTrusted($url), "The main domain \"$url\" should be trusted.");
        }
    }

    public function testTrustedSubDomains(): void
    {
        foreach (self::TRUSTED_SUB_DOMAINS as $url) {
            self::assertTrue(TrustedDomains::isTrusted($url), "The subdomain \"$url\" should be trusted.");
        }
    }

    public function testTrustedPortDomains(): void
    {
        foreach (self::TRUSTED_PORT_DOMAINS as $url) {
            self::assertTrue(TrustedDomains::isTrusted($url), "The domain with a port \"$url\" should be trusted.");
        }
    }

    public function testUrlWithoutHost(): void
    {
        self::assertFalse(TrustedDomains::isTrusted('not an url'));
    }

    public function testUntrustedDomains(): void
    {
        foreach (self::UNTRUSTED_DOMAINS as $url) {
            self::assertFalse(TrustedDomains::isTrusted($url), "The untrusted domain \"$url\" should not be trusted.");
        }
    }
}
