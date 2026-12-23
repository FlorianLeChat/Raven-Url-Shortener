<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use SensitiveParameter;
use Psr\Log\LoggerInterface;
use App\Domain\Link\Enum\ThreatType;
use App\Domain\Link\Port\ThreatChecker;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Link\Exception\ThreatCheckUnavailable;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;

/**
 * Checks the target URLs with the Lookup API of Google Safe Browsing (v4), which takes 500 URLs in a request and counts
 *  one request in the quota.
 * The key travels in a header rather than in the query documented by Google: the HTTP client logs the address of each
 *  request.
 * Google receives a URL without its user name, password and fragment, which it leaves out of its comparison. The path
 *  and the query stay: a harmful page may be known by them alone.
 * A failure is logged without any URL: `critical` when Google refuses the request, such as a wrong key, which only the
 *  administrator can fix and which closes the creation of links by default, `warning` when the quota is used up or the
 *  service does not answer.
 *
 * @see https://developers.google.com/safe-browsing/v4/lookup-api
 *
 * @author Claude
 */
final readonly class SafeBrowsingThreatChecker implements ThreatChecker
{
    /**
     * Address of the Lookup API.
     *
     * @author Claude
     */
    public const string ENDPOINT = 'https://safebrowsing.googleapis.com/v4/threatMatches:find';

    /**
     * URL sent to try a key.
     *
     * @author Claude
     */
    private const string SAMPLE_URL = 'https://www.example.com/';

    /**
     * User name and password of a URL, after its scheme. A backslash ends the host as a slash does, as in browsers: what
     *  follows it is not a password.
     *
     * @author Claude
     */
    private const string CREDENTIALS_PATTERN = '~^([a-z][a-z0-9+.-]*://)[^/?\\\\]*@~i';

    /**
     * Limits of the request: 3 seconds without data, 5 seconds at most in all, and no redirection.
     *
     * @author Claude
     */
    private const array REQUEST_LIMITS = [
        'timeout' => 3,
        'max_duration' => 5,
        'max_redirects' => 0
    ];

    public function __construct(
        private LoggerInterface $logger,
        private HttpClientInterface $httpClient
    ) {
    }

    /**
     * Removes the fragment, the user name and the password of the URL.
     *
     * @author Claude
     */
    private static function strip(string $url): string
    {
        return (string) preg_replace(self::CREDENTIALS_PATTERN, '$1', explode('#', $url, 2)[0]);
    }

    /**
     * Groups the threats of the matches by URL. A match without a URL, or of an unknown type, is left out.
     *
     * @param array<mixed> $answer
     * @return array<string, list<ThreatType>>
     *
     * @author Claude
     */
    private static function readMatches(array $answer): array
    {
        $threats = [];
        $matches = is_array($answer['matches'] ?? null) ? $answer['matches'] : [];

        foreach ($matches as $match) {
            $threat = is_array($match) ? $match['threat'] ?? null : null;
            $url = is_array($threat) ? $threat['url'] ?? null : null;
            $name = is_array($match) ? $match['threatType'] ?? null : null;
            $type = is_string($name) ? ThreatType::tryFrom($name) : null;

            if (is_string($url) && $type !== null && !in_array($type, $threats[$url] ?? [], true)) {
                $threats[$url][] = $type;
            }
        }

        return $threats;
    }

    /**
     * Status of the answer that failed, null when there was none.
     *
     * @author Claude
     */
    private static function getStatus(ExceptionInterface $exception): ?int
    {
        $status = $exception instanceof HttpExceptionInterface ? $exception->getResponse()->getInfo('http_code') : null;

        return is_int($status) ? $status : null;
    }

    /**
     * Tells whether Google refused the request itself, rather than being down or out of quota.
     *
     * @author Claude
     */
    private static function isRefusal(?int $status): bool
    {
        return $status !== null
            && $status < Response::HTTP_INTERNAL_SERVER_ERROR
            && $status !== Response::HTTP_TOO_MANY_REQUESTS;
    }

    /**
     * Logs the failure at the level its cause deserves.
     *
     * @author Claude
     */
    private function logFailure(ExceptionInterface $exception): void
    {
        $status = self::getStatus($exception);

        $this->logger->log(self::isRefusal($status) ? 'critical' : 'warning', 'Google Safe Browsing check failed.', [
            'status' => $status,
            'exception' => $exception::class
        ]);
    }

    /**
     * Sends the URLs to Google.
     *
     * @param list<string> $urls
     * @return array<mixed>
     * @throws ExceptionInterface
     *
     * @author Claude
     */
    private function ask(#[SensitiveParameter] string $apiKey, array $urls): array
    {
        $entries = array_map(static fn (string $url): array => ['url' => $url], array_values(array_unique($urls)));

        return $this->httpClient->request('POST', self::ENDPOINT, self::REQUEST_LIMITS + [
            'headers' => ['X-Goog-Api-Key' => $apiKey],
            'json' => [
                'client' => ['clientId' => 'raven-url-shortener', 'clientVersion' => '1.0.0'],
                'threatInfo' => [
                    'threatTypes' => array_column(ThreatType::cases(), 'value'),
                    'platformTypes' => ['ANY_PLATFORM'],
                    'threatEntryTypes' => ['URL'],
                    'threatEntries' => $entries
                ]
            ]
        ])->toArray();
    }

    public function acceptsKey(#[SensitiveParameter] string $apiKey): bool
    {
        try {
            $this->ask($apiKey, [self::SAMPLE_URL]);
        } catch (ExceptionInterface $exception) {
            return !self::isRefusal(self::getStatus($exception));
        }

        return true;
    }

    public function findThreats(#[SensitiveParameter] string $apiKey, array $urls): array
    {
        $sentUrls = array_combine($urls, array_map(self::strip(...), $urls));

        try {
            $answer = $this->ask($apiKey, array_values($sentUrls));
        } catch (ExceptionInterface $exception) {
            $this->logFailure($exception);

            throw new ThreatCheckUnavailable(!self::isRefusal(self::getStatus($exception)));
        }

        $threats = self::readMatches($answer);

        return array_filter(array_map(static fn (string $sentUrl): array => $threats[$sentUrl] ?? [], $sentUrls));
    }
}
