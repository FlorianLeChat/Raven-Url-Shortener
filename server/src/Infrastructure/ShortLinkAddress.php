<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Builds the address a short link opens at on the website, for the messages that leave the API: the API itself only
 *  names a link by its slug.
 *
 * @author Claude
 */
final readonly class ShortLinkAddress
{
    public function __construct(private InstanceSettingsRepository $settings)
    {
    }

    /**
     * Address of the short link, empty when the administrator has not set the address of the website.
     *
     * @author Claude
     */
    public function build(string $slug): string
    {
        $siteUrl = rtrim($this->settings->get()->website->frontendUrl, '/');

        return $siteUrl === '' ? '' : $siteUrl . '/redirect/' . rawurlencode($slug);
    }
}
