<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

/**
 * Base address of the shortener (its website or its API), to recognize a target URL that leads back to it.
 * Two addresses match on their host, ignoring the case, a leading `www.`, a trailing dot, the scheme and the port,
 *  then on the path the shortener lives under, segment by segment and ignoring the case: a site published under
 *  `/raven` covers `/raven` and `/raven/redirect/abc`, not `/ravens`.
 *
 * @author Claude
 */
final readonly class ShortenerAddress
{
    /**
     * Leading `www.` of a host.
     */
    private const string WWW_PREFIX = '/^www\./';

    private function __construct(
        private string $host,
        private string $path
    ) {
    }

    /**
     * Reads a base address, or a target URL to compare with one.
     * @return self|null Null for an address without a host, such as an empty setting.
     */
    public static function fromUrl(string $url): ?self
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            return null;
        }

        $host = (string) preg_replace(self::WWW_PREFIX, '', rtrim(strtolower($host), '.'));
        $path = rtrim(strtolower((string) parse_url($url, PHP_URL_PATH)), '/');

        return new self($host, $path);
    }

    /**
     * Tells whether the URL leads to this address or to a page under it.
     */
    public function covers(string $url): bool
    {
        $target = self::fromUrl($url);
        $isSameHost = $target !== null && $target->host === $this->host;

        return $isSameHost && ($target->path === $this->path || str_starts_with($target->path, $this->path . '/'));
    }
}
