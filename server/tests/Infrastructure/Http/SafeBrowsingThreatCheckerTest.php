<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use App\Domain\Link\Enum\ThreatType;
use App\Tests\Mock\HttpClientResponseFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpClient\MockHttpClient;
use App\Infrastructure\Http\SafeBrowsingThreatChecker;

/**
 * Tests of what SafeBrowsingThreatChecker sends to Google.
 *
 * @author Claude
 */
final class SafeBrowsingThreatCheckerTest extends TestCase
{
    /**
     * @return array<string, array{string, string}> URL of the link, then URL Google receives.
     *
     * @author Claude
     */
    public static function provideUrls(): array
    {
        $host = HttpClientResponseFactory::SUSPECTED_HOST;

        return [
            'path and query' => ["https://$host/a?b=c@d", "https://$host/a?b=c@d"],
            'fragment' => ["https://$host/a?b=c#token@e", "https://$host/a?b=c"],
            'credentials' => ["HTTPS://user:p@ss@$host:8443/a", "HTTPS://$host:8443/a"],
            'at sign in the path' => ["https://$host/@user", "https://$host/@user"],
            'backslash' => ["https://$host\\@example.com/", "https://$host\\@example.com/"]
        ];
    }

    #[DataProvider('provideUrls')]
    public function testSentUrl(string $url, string $sentUrl): void
    {
        $factory = new HttpClientResponseFactory();
        $checker = new SafeBrowsingThreatChecker(new NullLogger(), new MockHttpClient($factory));

        $threats = $checker->findThreats('google-api-key', [$url, 'https://www.example.com/#safe']);
        $body = json_decode($factory->requests[0]['options']['body'], true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(
            [['url' => $sentUrl], ['url' => 'https://www.example.com/']],
            $body['threatInfo']['threatEntries']
        );

        if (parse_url($sentUrl, PHP_URL_HOST) === HttpClientResponseFactory::SUSPECTED_HOST) {
            self::assertSame([$url => [ThreatType::SocialEngineering]], $threats);
        }
    }
}
