<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Psr\Log\LoggerInterface;
use App\Domain\Link\Port\UrlChecker;
use Symfony\Component\Stopwatch\Stopwatch;
use App\Domain\Link\Exception\UnreachableUrl;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * Makes sure the target URL of a link answers before the link is saved, with a status the administrator accepts, after
 *  the redirections they allow (see TargetCheckSettings). The body is never downloaded.
 * The HTTP client refuses private network addresses outside the test environment (see `config/services.php`).
 * The check is logged with the host of the URL only, at `debug`, or at `warning` when it fails.
 * Every failure answers the same message: the errors of the HTTP client tell a private host refused
 *  from a DNS failure, a timeout or a TLS error, and would let a caller probe the network of the server.
 */
final readonly class HttpUrlChecker implements UrlChecker
{
    /**
     * Options of the request: 3 seconds without data, 5 seconds at most in all.
     */
    private const array REQUEST_OPTIONS = [
        'timeout' => 3,
        'max_duration' => 5
    ];

    public function __construct(
        private LoggerInterface $logger,
        private HttpClientInterface $httpClient,
        private InstanceSettingsRepository $settings
    ) {
    }

    /**
     * @return string URL that answered, after the redirections if there were any.
     * @throws UnreachableUrl When the URL is unreachable or does not answer with an accepted status.
     */
    public function check(string $url): string
    {
        $timer = new Stopwatch(true)->start('url_check');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $targetCheck = $this->settings->get()->links->targetCheck;
        $options = self::REQUEST_OPTIONS + ['max_redirects' => $targetCheck->maxRedirects];

        try {
            $response = $this->httpClient->request('GET', $url, $options);
            $statusCode = $response->getStatusCode();
            $finalUrl = $response->getInfo('url');

            $response->cancel();
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('URL check of {host} failed: {message}', [
                'host' => $host,
                'message' => str_replace($url, $host, $exception->getMessage()),
                'duration_ms' => $timer->getDuration()
            ]);

            throw new UnreachableUrl($url);
        }

        $this->logger->debug('URL check of {host}: {status} ({duration_ms} ms).', [
            'host' => $host,
            'status' => $statusCode,
            'duration_ms' => $timer->getDuration()
        ]);

        if (!$targetCheck->accepts($statusCode)) {
            throw new UnreachableUrl($url);
        }

        return is_string($finalUrl) ? $finalUrl : $url;
    }
}
