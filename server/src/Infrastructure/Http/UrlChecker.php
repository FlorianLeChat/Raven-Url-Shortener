<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Psr\Log\LoggerInterface;
use Symfony\Component\Stopwatch\Stopwatch;
use App\Infrastructure\Logging\LogSanitizer;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\Exception\DataValidationException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * Makes sure the target URL of a link answers before the link is saved, following at most one redirection.
 * The body of a 200 response is never downloaded, and only the start of any other one is read. A site refusing
 *  the check itself (firewall, rate limiting, bot challenge) counts as reachable.
 * The HTTP client refuses private network addresses outside the test environment (see `config/services.php`).
 * The check is logged with the host of the URL only, at `debug`, or at `warning` when it fails.
 * Every failure answers the same message: the errors of the HTTP client tell a private host refused
 *  from a DNS failure, a timeout or a TLS error, and would let a caller probe the network of the server.
 */
final readonly class UrlChecker
{
    /**
     * Options of the request: 5 seconds without data, 10 seconds at most in all.
     */
    private const array REQUEST_OPTIONS = [
        'timeout' => 5,
        'max_duration' => 10,
        'max_redirects' => 1
    ];

    /**
     * Bytes of the body read to recognize a firewall page (64 KiB).
     */
    private const int MAX_BODY_LENGTH = 65536;

    public function __construct(
        private LoggerInterface $logger,
        private HttpClientInterface $httpClient,
        private TranslatorInterface $translator
    ) {
    }

    /**
     * Reads the start of the body, then drops the rest of the download.
     * @throws ExceptionInterface
     */
    private function readBodyStart(ResponseInterface $response): string
    {
        $body = '';

        foreach ($this->httpClient->stream($response) as $chunk) {
            $body .= $chunk->getContent();

            if (strlen($body) >= self::MAX_BODY_LENGTH) {
                $response->cancel();
                break;
            }
        }

        return substr($body, 0, self::MAX_BODY_LENGTH);
    }

    /**
     * Tells whether the target site refused the check itself rather than being unreachable.
     *  Only the start of the body is searched for the challenge keywords.
     * @throws ExceptionInterface
     */
    private function isBlockedRequest(string $host, ResponseInterface $response): bool
    {
        $content = strtolower($this->readBodyStart($response));
        $keywords = str_contains($content, 'access denied') || str_contains($content, 'verify you are human');
        $isBlocked = in_array($response->getStatusCode(), [403, 429], true) || $keywords;

        if ($isBlocked) {
            $this->logger->warning('URL check of {host} blocked by a firewall or a rate limit.', ['host' => $host]);
        }

        return $isBlocked;
    }

    /**
     * Builds the violation of an unreachable URL.
     */
    private function createException(string $url): DataValidationException
    {
        return new DataValidationException(['url' => [[
            'code' => 'UNREACHABLE_URL_ERROR',
            'value' => $url,
            'message' => $this->translator->trans('unreachable_url', domain: 'link')
        ]]]);
    }

    /**
     * @throws DataValidationException When the URL is unreachable or does not answer with a 200 status.
     */
    public function check(string $url): void
    {
        $timer = new Stopwatch(true)->start('url_check');
        $host = (string) parse_url($url, PHP_URL_HOST);

        try {
            $response = $this->httpClient->request('GET', $url, self::REQUEST_OPTIONS);
            $statusCode = $response->getStatusCode();
            $isFailed = $statusCode !== 200 && !$this->isBlockedRequest($host, $response);

            $response->cancel();
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('URL check of {host} failed: {message}', [
                'host' => $host,
                'message' => LogSanitizer::text(str_replace($url, $host, $exception->getMessage())),
                'duration_ms' => $timer->getDuration()
            ]);

            throw $this->createException($url);
        }

        $this->logger->debug('URL check of {host}: {status} ({duration_ms} ms).', [
            'host' => $host,
            'status' => $statusCode,
            'duration_ms' => $timer->getDuration()
        ]);

        if ($isFailed) {
            throw $this->createException($url);
        }
    }
}
