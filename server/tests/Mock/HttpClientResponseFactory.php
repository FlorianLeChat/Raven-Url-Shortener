<?php

namespace App\Tests\Mock;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Mocked HTTP responses of the test environment: they replace the requests checking
 *  the shortened URLs, so the tests never reach the network.
 */
final class HttpClientResponseFactory
{
    public const string UNREACHABLE_HOST = 'unreachable.example.com';

    public const string NOT_FOUND_HOST = 'not-found.example.com';

    public const string FORBIDDEN_HOST = 'forbidden.example.com';

    public const string LARGE_PAGE_HOST = 'large-page.example.com';

    /**
     * Answers the scenario picked by the host of the URL: a transport error, a 404 status,
     *  a 403 status with a firewall page, a 404 status whose challenge keywords lie past the 64 KiB
     *  read by the check, or a 200 status for any other host.
     */
    public function __invoke(string $method, string $url): MockResponse
    {
        return match (parse_url($url, PHP_URL_HOST)) {
            self::UNREACHABLE_HOST => new MockResponse(info: ['error' => 'Could not resolve host.']),
            self::NOT_FOUND_HOST => new MockResponse(info: ['http_code' => 404]),
            self::FORBIDDEN_HOST => new MockResponse('Access denied', ['http_code' => 403]),
            self::LARGE_PAGE_HOST => new MockResponse(
                [str_repeat('a', 65536), 'Verify you are human'],
                ['http_code' => 404]
            ),
            default => new MockResponse('OK')
        };
    }
}
