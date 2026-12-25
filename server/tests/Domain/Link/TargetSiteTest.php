<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\TargetSite;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of TargetSite.
 *
 * @author Claude
 */
final class TargetSiteTest extends TestCase
{
    #[DataProvider('provideUrls')]
    public function testFromUrl(string $url, string $site): void
    {
        self::assertSame($site, TargetSite::fromUrl($url));
    }

    /**
     * @return array<string, array{string, string}>
     *
     * @author Claude
     */
    public static function provideUrls(): array
    {
        return [
            'subdomain' => ['https://login.Example.com/page', 'example.com'],
            'final dot' => ['https://example.com./', 'example.com'],
            'public suffix of two labels' => ['https://www.shop.co.uk/', 'shop.co.uk'],
            'host giving subdomains' => ['https://someone.github.io/page', 'someone.github.io'],
            'host giving paths' => ['https://docs.google.com/forms/d/1/?usp=share', 'docs.google.com/forms/d/1'],
            'IPv4 address' => ['http://203.0.113.10/page', '203.0.113.10'],
            'IPv6 address' => ['http://[2001:db8::1]/page', '[2001:db8::1]']
        ];
    }
}
