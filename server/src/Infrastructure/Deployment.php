<?php

declare(strict_types=1);

namespace App\Infrastructure;

/**
 * Deployment running the API (`ENVIRONMENT`), told to the readers of its emails and link events so they can tell
 *  a test deployment from the production. Kernel::symfonyEnvironment() derives the Symfony environment from it.
 */
final readonly class Deployment
{
    /**
     * Value of `ENVIRONMENT` in production.
     */
    public const string PRODUCTION = 'production';

    /**
     * @param string $environment `ENVIRONMENT`: `production`, `test` or `development`.
     * @param string $version `VERSION`, the version of the API.
     */
    public function __construct(
        public string $environment,
        public string $version
    ) {
    }

    /**
     * Tells whether this deployment is the production one.
     */
    public function isProduction(): bool
    {
        return $this->environment === self::PRODUCTION;
    }
}
