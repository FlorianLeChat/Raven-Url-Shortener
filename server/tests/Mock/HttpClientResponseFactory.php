<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use Symfony\Component\HttpClient\Response\MockResponse;
use App\Infrastructure\Http\SafeBrowsingThreatChecker;

/**
 * Mocked HTTP responses of the test environment: they replace the requests checking
 *  the shortened URLs and the webhook requests, so the tests never reach the network.
 */
final class HttpClientResponseFactory
{
    public const string UNREACHABLE_HOST = 'unreachable.example.com';

    public const string NOT_FOUND_HOST = 'not-found.example.com';

    public const string FORBIDDEN_HOST = 'forbidden.example.com';

    public const string LARGE_PAGE_HOST = 'large-page.example.com';

    public const string NO_ECHO_HOST = 'no-echo.example.com';

    public const string LARGE_ANSWER_HOST = 'large-answer.example.com';

    public const string NTFY_HOST = 'ntfy.example.com';

    public const string MATTERMOST_HOST = 'mattermost.example.com';

    public const string DISCORD_HOST = 'discord.com';

    /**
     * Host of the URLs Google Safe Browsing suspects.
     */
    public const string SUSPECTED_HOST = 'suspected.example.com';

    /**
     * Host of the URLs that redirect to SUSPECTED_HOST.
     */
    public const string REDIRECTING_HOST = 'redirecting.example.com';

    /**
     * Status Google Safe Browsing answers, so a test can make it refuse the key or run out of quota.
     */
    public int $safeBrowsingStatus = 200;

    /**
     * URL that makes Google Safe Browsing refuse the whole batch it is in, null for none.
     */
    public ?string $refusedUrl = null;

    /**
     * @var array<int, array{method: string, url: string, options: array<string, mixed>}> Requests received,
     *  so the tests can read the webhook requests.
     */
    public array $requests = [];

    /**
     * Reads the challenge of a webhook verification request, null for any other request.
     *
     * @param array<string, mixed> $options
     */
    private static function getChallenge(array $options): ?string
    {
        $body = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true);
        $challenge = is_array($body) ? ($body['data']['challenge'] ?? null) : null;

        return is_string($challenge) ? $challenge : null;
    }

    /**
     * Answers a check of Google Safe Browsing: a phishing match, twice, for each URL on SUSPECTED_HOST, and a match of a
     *  type the API does not know.
     *
     * @param array<string, mixed> $options
     */
    private function checkThreats(array $options): MockResponse
    {
        $body = json_decode(is_string($options['body'] ?? null) ? $options['body'] : '', true);
        $matches = [];

        foreach ($body['threatInfo']['threatEntries'] as $threat) {
            if (parse_url($threat['url'], PHP_URL_HOST) === self::SUSPECTED_HOST) {
                $matches[] = ['threatType' => 'SOCIAL_ENGINEERING', 'threat' => $threat];
                $matches[] = ['threatType' => 'SOCIAL_ENGINEERING', 'threat' => $threat];
                $matches[] = ['threatType' => 'UNKNOWN', 'threat' => $threat];
            }
        }

        $urls = array_column($body['threatInfo']['threatEntries'], 'url');
        $isRefused = $this->refusedUrl !== null && in_array($this->refusedUrl, $urls, true);

        return new MockResponse(
            (string) json_encode($matches === [] ? (object) [] : ['matches' => $matches]),
            ['http_code' => $isRefused ? 400 : $this->safeBrowsingStatus]
        );
    }

    /**
     * Answers the scenario picked by the host of the URL: a transport error, a 404 status,
     *  a 403 status with a firewall page, a page reached through a redirection to SUSPECTED_HOST, a 404 status whose challenge keywords lie past the 64 KiB
     *  read by the check, a 200 status ignoring the challenge of a webhook verification or burying it
     *  in a long body, the answer of ntfy, Mattermost or Discord to a message they accept, or a 200 status for any other host,
     *  echoing the challenge of a verification.
     *
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options = []): MockResponse
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

        if ($url === SafeBrowsingThreatChecker::ENDPOINT) {
            return $this->checkThreats($options);
        }

        return match (parse_url($url, PHP_URL_HOST)) {
            self::UNREACHABLE_HOST => new MockResponse(info: ['error' => 'Could not resolve host.']),
            self::NOT_FOUND_HOST => new MockResponse(info: ['http_code' => 404]),
            self::FORBIDDEN_HOST => new MockResponse('Access denied', ['http_code' => 403]),
            self::LARGE_PAGE_HOST => new MockResponse(
                [str_repeat('a', 65536), 'Verify you are human'],
                ['http_code' => 404]
            ),
            self::REDIRECTING_HOST => new MockResponse('OK', ['url' => sprintf('https://%s/', self::SUSPECTED_HOST)]),
            self::NO_ECHO_HOST => new MockResponse('OK'),
            self::LARGE_ANSWER_HOST => new MockResponse([str_repeat('a', 512), (string) self::getChallenge($options)]),
            self::NTFY_HOST => new MockResponse((string) json_encode([
                'id' => 'xE73Iyuabi',
                'event' => 'message',
                'topic' => 'raven',
                'message' => $options['body'] ?? ''
            ])),
            self::MATTERMOST_HOST => new MockResponse('ok'),
            self::DISCORD_HOST => new MockResponse(info: ['http_code' => 204]),
            default => new MockResponse(self::getChallenge($options) ?? 'OK')
        };
    }
}
