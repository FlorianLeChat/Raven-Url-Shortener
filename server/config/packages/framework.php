<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Tests\Mock\HttpClientResponseFactory;

/**
 * The property info reads the types of the promoted constructor parameters, the default of Symfony 8.
 *
 * @see https://symfony.com/doc/current/configuration.html
 */
return App::config([
    'framework' => [
        'secret' => '%env(SECRET)%',
        'property_info' => [
            'with_constructor_extractor' => true,
        ],
    ],
    'when@test' => [
        'framework' => [
            'test' => true,
            'http_client' => [
                'mock_response_factory' => HttpClientResponseFactory::class,
            ],
        ],
    ],
    'when@prod' => [
        'parameters' => [
            'app.trusted_proxies' => 'private_ranges',
        ],
        'framework' => [
            'trusted_proxies' => (string) env('TRUSTED_PROXIES')->default('app.trusted_proxies'),
            'trusted_headers' => [
                'x-forwarded-for',
                'x-forwarded-host',
                'x-forwarded-proto',
                'x-forwarded-port',
                'x-forwarded-prefix',
            ],
        ],
    ],
]);
