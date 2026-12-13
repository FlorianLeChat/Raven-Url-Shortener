<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use PHPUnit\Framework\TestCase;
use App\Domain\Statistics\Enum\Device;
use App\Domain\Statistics\Enum\Browser;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Statistics\ValueObject\Visitor;
use App\Domain\Statistics\Enum\OperatingSystem;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Infrastructure\Http\VisitorValueResolver;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Tests of VisitorValueResolver.
 *
 * @author Claude
 */
final class VisitorValueResolverTest extends TestCase
{
    /**
     * User agents of real browsers and robots, with the visitor they describe.
     *
     * @return iterable<string, array{string, Browser, OperatingSystem, Device}>
     */
    public static function userAgentProvider(): iterable
    {
        yield 'Chrome on Windows' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 '
                . 'Safari/537.36',
            Browser::Chrome,
            OperatingSystem::Windows,
            Device::Desktop
        ];
        yield 'Edge on Windows' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 '
                . 'Safari/537.36 Edg/131.0.0.0',
            Browser::Edge,
            OperatingSystem::Windows,
            Device::Desktop
        ];
        yield 'Safari on iPhone' => [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) '
                . 'Version/18.1 Mobile/15E148 Safari/604.1',
            Browser::Safari,
            OperatingSystem::Ios,
            Device::Mobile
        ];
        yield 'Safari on iPad' => [
            'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) '
                . 'Version/17.0 Mobile/15E148 Safari/604.1',
            Browser::Safari,
            OperatingSystem::Ios,
            Device::Tablet
        ];
        yield 'Firefox on Linux' => [
            'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
            Browser::Firefox,
            OperatingSystem::Linux,
            Device::Desktop
        ];
        yield 'Samsung Internet on Android' => [
            'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) '
                . 'SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36',
            Browser::Samsung,
            OperatingSystem::Android,
            Device::Mobile
        ];
        yield 'Chrome on an Android tablet' => [
            'Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 '
                . 'Safari/537.36',
            Browser::Chrome,
            OperatingSystem::Android,
            Device::Tablet
        ];
        yield 'Opera on macOS' => [
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) '
                . 'Chrome/131.0.0.0 Safari/537.36 OPR/116.0.0.0',
            Browser::Opera,
            OperatingSystem::MacOs,
            Device::Desktop
        ];
        yield 'Chrome on ChromeOS' => [
            'Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 '
                . 'Safari/537.36',
            Browser::Chrome,
            OperatingSystem::ChromeOs,
            Device::Desktop
        ];
        yield 'Robot' => [
            'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            Browser::Other,
            OperatingSystem::Other,
            Device::Bot
        ];
        yield 'No user agent' => ['', Browser::Other, OperatingSystem::Other, Device::Desktop];
    }

    #[DataProvider('userAgentProvider')]
    public function testUserAgentIsClassified(
        string $userAgent,
        Browser $browser,
        OperatingSystem $system,
        Device $device
    ): void {
        $request = new Request(server: ['HTTP_USER_AGENT' => $userAgent]);
        $visitor = self::resolve($request);

        self::assertSame($browser, $visitor->browser);
        self::assertSame($system, $visitor->operatingSystem);
        self::assertSame($device, $visitor->device);
    }

    public function testReferrerKeepsTheHostOnly(): void
    {
        $referrers = [
            'WWW.LinkedIn.com' => 'linkedin.com',
            't.co' => 't.co',
            'xn--bcher-kva.example' => 'xn--bcher-kva.example',
            'https://example.com/path' => '',
            'localhost' => '',
            '' => ''
        ];

        foreach ($referrers as $referrer => $host) {
            $request = new Request(['referrer' => $referrer]);

            self::assertSame($host, self::resolve($request)->referrerHost, $referrer);
        }

        $other = new VisitorValueResolver()->resolve(new Request(), new ArgumentMetadata('a', 'string', false, false, null));

        self::assertSame([], $other);
    }

    /**
     * Resolves the visitor of the request.
     */
    private static function resolve(Request $request): Visitor
    {
        $argument = new ArgumentMetadata('visitor', Visitor::class, false, false, null);
        $visitors = new VisitorValueResolver()->resolve($request, $argument);

        self::assertIsArray($visitors);
        self::assertCount(1, $visitors);

        return $visitors[0];
    }
}
