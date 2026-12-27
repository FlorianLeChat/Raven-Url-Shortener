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
        'https://www.wikipedia.org/wiki/Raven',
        'https://www.facebook.com/user',
        'https://www.twitter.com/user/status/1234567890',
        'https://www.instagram.com/p/1234567890/',
    ];

    private const array TRUSTED_SUB_DOMAINS = [
        'https://subdomain.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://subdomain.wikipedia.org/wiki/Raven',
        'https://subdomain.facebook.com/user',
        'https://subdomain.twitter.com/user/status/1234567890',
        'https://subdomain.instagram.com/p/1234567890/',
    ];

    private const array TRUSTED_PORT_DOMAINS = [
        'https://www.youtube.com:443/watch?v=dQw4w9WgXcQ',
        'https://www.wikipedia.org:443/wiki/Raven',
        'https://www.facebook.com:443/user',
        'https://www.twitter.com:443/user/status/1234567890',
        'https://www.instagram.com:443/p/1234567890/',
    ];

    private const array UNTRUSTED_DOMAINS = [
        'https://www.untrusted-youtube.com/watch?v=dQw4w9WgXcQ',
        'https://www.untrusted-wikipedia.org/wiki/Raven',
        'https://www.untrusted-facebook.com/user',
        'https://www.untrusted-twitter.com/user/status/1234567890',
        'https://www.untrusted-instagram.com/p/1234567890/'
    ];

    /**
     * Pages anybody can publish on a known domain.
     *
     * @author Claude
     */
    private const array PUBLISHED_PAGES = [
        'https://sites.google.com/view/example',
        'https://docs.google.com/forms/d/e/example/viewform',
        'https://forms.microsoft.com/r/example',
        'https://www.dropbox.com/scl/fi/example/invoice.pdf',
        'https://example.zendesk.com/hc/en-us',
        'https://medium.com/@example/article'
    ];

    private const array REDIRECTIONS = [
        'https://www.reddit.com/url?q=https://evil.example',
        'https://www.reddit.com/url/?q=evil.example',
        'https://www.bing.com/ck/a?u=a1aHR0cHM6Ly9ldmlsLmV4YW1wbGU',
        'https://www.facebook.com/l.php?u=https%3A%2F%2Fevil.example',
        'https://www.youtube.com/redirect?q=https%253A%252F%252Fevil.example',
        'https://www.pinterest.com/share#//evil.example'
    ];

    public function testPublishedPages(): void
    {
        foreach (self::PUBLISHED_PAGES as $url) {
            self::assertFalse(TrustedDomains::isTrusted($url, TrustedDomains::DEFAULT_DOMAINS), "The page \"$url\" should not be trusted.");
        }
    }

    public function testTrustedMainDomains(): void
    {
        foreach (self::TRUSTED_MAIN_DOMAINS as $url) {
            self::assertTrue(TrustedDomains::isTrusted($url, TrustedDomains::DEFAULT_DOMAINS), "The main domain \"$url\" should be trusted.");
        }
    }

    public function testTrustedSubDomains(): void
    {
        foreach (self::TRUSTED_SUB_DOMAINS as $url) {
            self::assertTrue(TrustedDomains::isTrusted($url, TrustedDomains::DEFAULT_DOMAINS), "The subdomain \"$url\" should be trusted.");
        }
    }

    public function testTrustedPortDomains(): void
    {
        foreach (self::TRUSTED_PORT_DOMAINS as $url) {
            self::assertTrue(TrustedDomains::isTrusted($url, TrustedDomains::DEFAULT_DOMAINS), "The domain with a port \"$url\" should be trusted.");
        }
    }

    public function testUrlWithoutHost(): void
    {
        self::assertFalse(TrustedDomains::isTrusted('not an url', TrustedDomains::DEFAULT_DOMAINS));
    }

    public function testUntrustedDomains(): void
    {
        foreach (self::UNTRUSTED_DOMAINS as $url) {
            self::assertFalse(TrustedDomains::isTrusted($url, TrustedDomains::DEFAULT_DOMAINS), "The untrusted domain \"$url\" should not be trusted.");
        }

        foreach (self::REDIRECTIONS as $url) {
            self::assertFalse(TrustedDomains::isTrusted($url, TrustedDomains::DEFAULT_DOMAINS), "The redirection \"$url\" should not be trusted.");
        }
    }

    public function testDestinations(): void
    {
        $consentUrl = 'https://consent.youtube.com/m?continue=https%3A%2F%2Fwww.youtube.com%2F';
        $redirectorUrl = 'https://www.youtube.com/redirect?q=evil.example';

        self::assertTrue(TrustedDomains::isTrustedDestination($consentUrl, TrustedDomains::DEFAULT_DOMAINS));
        self::assertFalse(TrustedDomains::isTrustedDestination($redirectorUrl, TrustedDomains::DEFAULT_DOMAINS));
        self::assertFalse(TrustedDomains::isTrustedDestination('https://evil.example/', TrustedDomains::DEFAULT_DOMAINS));
    }

    public function testDomainsOfTheAdministrator(): void
    {
        $domains = ['example.org'];

        self::assertTrue(TrustedDomains::isTrusted('https://www.example.org/page', $domains));
        self::assertTrue(TrustedDomains::isTrusted('https://docs.example.org/page', $domains));
        self::assertFalse(TrustedDomains::isTrusted('https://www.youtube.com/watch', $domains));
        self::assertFalse(TrustedDomains::isTrusted('https://www.example.org/page', []));
    }
}
