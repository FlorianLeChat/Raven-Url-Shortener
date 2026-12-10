<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Link\Port\ShortenerAddresses;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Gives the address of the website (`FRONTEND_URL`) and the one the API was called at, read from the current
 *  request (behind the trusted proxies) at each call, so the worker keeps no state between requests.
 * Outside a request, only the website is listed.
 *
 * @author Claude
 */
final readonly class RequestShortenerAddresses implements ShortenerAddresses
{
    /**
     * @param string $siteUrl Address of the public website (`FRONTEND_URL`), empty for none.
     */
    public function __construct(
        private RequestStack $requestStack,
        private string $siteUrl
    ) {
    }

    /**
     * @inheritDoc
     */
    public function list(): array
    {
        $request = $this->requestStack->getMainRequest();
        $apiUrl = $request === null ? '' : $request->getSchemeAndHttpHost() . $request->getBasePath();

        return array_values(array_filter([$this->siteUrl, $apiUrl], static fn (string $url): bool => $url !== ''));
    }
}
