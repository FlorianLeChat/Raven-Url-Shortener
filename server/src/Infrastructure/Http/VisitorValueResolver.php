<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Statistics\Enum\Device;
use App\Domain\Statistics\Enum\Browser;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Statistics\ValueObject\Visitor;
use App\Domain\Statistics\Enum\OperatingSystem;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Gives an action argument typed Visitor what the statistics keep of the visitor: the families of the browser,
 *  the operating system and the device read from the `User-Agent` header, which is then forgotten, and the host
 *  the website read from the referrer of the page, sent in the `referrer` query parameter, since the request comes
 *  from the website itself. A query parameter rather than a header keeps the request simple: a custom header would
 *  cost a CORS preflight to every visit. A value that is not a host name counts as a direct visit.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 *
 * @author Claude
 */
final readonly class VisitorValueResolver implements ValueResolverInterface
{
    /**
     * Robots naming themselves in their user agent.
     */
    private const string BOT_PATTERN = '/bot|crawl|spider|slurp|headless|lighthouse|preview|curl|wget|python/i';

    /**
     * Browsers, the first match winning: Edge, Opera and Samsung Internet also name Chrome and Safari,
     *  and Chrome also names Safari.
     *
     * @var array<string, Browser>
     */
    private const array BROWSER_PATTERNS = [
        '/Edg(e|A|iOS)?\//' => Browser::Edge,
        '/OPR\/|Opera/' => Browser::Opera,
        '/SamsungBrowser\//' => Browser::Samsung,
        '/Firefox\/|FxiOS\//' => Browser::Firefox,
        '/Chrome\/|CriOS\//' => Browser::Chrome,
        '/Version\/[\d.]+.*Safari\//' => Browser::Safari
    ];

    /**
     * Operating systems, the first match winning: Android and ChromeOS also name Linux, and iOS names Mac OS X.
     *
     * @var array<string, OperatingSystem>
     */
    private const array SYSTEM_PATTERNS = [
        '/iPhone|iPad|iPod/' => OperatingSystem::Ios,
        '/Android/' => OperatingSystem::Android,
        '/CrOS/' => OperatingSystem::ChromeOs,
        '/Windows/' => OperatingSystem::Windows,
        '/Macintosh|Mac OS X/' => OperatingSystem::MacOs,
        '/Linux/' => OperatingSystem::Linux
    ];

    /**
     * Tablets: an iPad, a device naming itself a tablet, or an Android device without the `Mobile` token.
     */
    private const string TABLET_PATTERN = '/iPad|Tablet|Android(?!.*Mobile)/';

    /**
     * Phones.
     */
    private const string MOBILE_PATTERN = '/Mobi|iPhone|iPod|Android/';

    /**
     * Host name made of labels of letters, digits and inner dashes, punycode included, with at least one dot.
     */
    private const string HOST_PATTERN = '/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/D';

    /**
     * Finds the first value whose pattern matches the user agent.
     *
     * @template T
     * @param array<string, T> $patterns
     * @param T $default
     * @return T
     */
    private static function match(string $userAgent, array $patterns, mixed $default): mixed
    {
        foreach ($patterns as $pattern => $value) {
            if (preg_match($pattern, $userAgent) === 1) {
                return $value;
            }
        }

        return $default;
    }

    /**
     * Tells the kind of device of the user agent, a robot first.
     */
    private static function getDevice(string $userAgent): Device
    {
        return match (true) {
            preg_match(self::BOT_PATTERN, $userAgent) === 1 => Device::Bot,
            preg_match(self::TABLET_PATTERN, $userAgent) === 1 => Device::Tablet,
            preg_match(self::MOBILE_PATTERN, $userAgent) === 1 => Device::Mobile,
            default => Device::Desktop
        };
    }

    /**
     * Keeps the host of the referrer, lowercase and without its `www.` label, or an empty string for a direct visit.
     */
    private static function getReferrerHost(string $referrer): string
    {
        $host = strtolower(trim($referrer));
        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;

        return preg_match(self::HOST_PATTERN, $host) === 1 ? $host : '';
    }

    /**
     * Builds the visitor when the argument asks for one.
     *
     * @return iterable<Visitor>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== Visitor::class) {
            return [];
        }

        $userAgent = $request->headers->get('User-Agent') ?? '';

        return [new Visitor(
            self::match($userAgent, self::BROWSER_PATTERNS, Browser::Other),
            self::match($userAgent, self::SYSTEM_PATTERNS, OperatingSystem::Other),
            self::getDevice($userAgent),
            self::getReferrerHost($request->query->getString('referrer'))
        )];
    }
}
