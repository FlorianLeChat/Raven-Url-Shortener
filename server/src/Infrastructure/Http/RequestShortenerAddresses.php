<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Link\Port\ShortenerAddresses;
use Symfony\Component\HttpFoundation\RequestStack;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Gives the address of the website (see WebsiteSettings::$frontendUrl) and the one the API was called at, read
 *  from the settings and the current request (behind the trusted proxies) at each call, so the worker keeps no state
 *  between requests.
 * Outside a request, only the website is listed.
 *
 * @author Claude
 */
final readonly class RequestShortenerAddresses implements ShortenerAddresses
{
    public function __construct(
        private RequestStack $requestStack,
        private InstanceSettingsRepository $settings
    ) {
    }

    /**
     * @inheritDoc
     */
    public function list(): array
    {
        $request = $this->requestStack->getMainRequest();
        $apiUrl = $request === null ? '' : $request->getSchemeAndHttpHost() . $request->getBasePath();

        $siteUrl = $this->settings->get()->website->frontendUrl;

        return array_values(array_filter([$siteUrl, $apiUrl], static fn (string $url): bool => $url !== ''));
    }
}
