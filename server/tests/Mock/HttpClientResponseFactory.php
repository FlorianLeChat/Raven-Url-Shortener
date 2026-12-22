<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use Symfony\Component\HttpClient\Response\MockResponse;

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
     * Answers the scenario picked by the host of the URL: a transport error, a 404 status,
     *  a 403 status with a firewall page, a 404 status whose challenge keywords lie past the 64 KiB
     *  read by the check, a 200 status ignoring the challenge of a webhook verification or burying it
     *  in a long body, the answer of ntfy, Mattermost or Discord to a message they accept, or a 200 status for any other host,
     *  echoing the challenge of a verification.
     *
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options = []): MockResponse
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

        return match (parse_url($url, PHP_URL_HOST)) {
            self::UNREACHABLE_HOST => new MockResponse(info: ['error' => 'Could not resolve host.']),
            self::NOT_FOUND_HOST => new MockResponse(info: ['http_code' => 404]),
            self::FORBIDDEN_HOST => new MockResponse('Access denied', ['http_code' => 403]),
            self::LARGE_PAGE_HOST => new MockResponse(
                [str_repeat('a', 65536), 'Verify you are human'],
                ['http_code' => 404]
            ),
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
