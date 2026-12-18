<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

/**
 * The Redis adapter of the chain connects through `default_redis_provider`. The shared pool falls back on
 *  the database when Valkey is down; the state of the rate limiters lives in Valkey only, written at each
 *  request (see `config/packages/rate_limiter.php`). The limiters of the link passwords keep their state
 *  in the database alone, which outlives a Valkey outage. The database keeps expired items until `cache:pool:prune`
 *  deletes them, every day (see RavenScheduleProvider).
 * The credentials of the DSN are encoded, so a username or a password may hold `@`, `:` or `/`.
 *
 * @see https://symfony.com/doc/current/cache.html
 */
return App::config([
    'framework' => [
        'cache' => [
            'pools' => [
                'cache.link_password_limiter' => [
                    'adapter' => 'cache.app',
                ],
            ],
        ],
    ],
    'when@prod' => [
        'framework' => [
            'cache' => [
                'app' => 'app.shared_cache_pool',
                'system' => 'cache.adapter.system',
                'default_redis_provider' => 'redis://'
                    . '%env(urlencode:CACHE_USERNAME)%:%env(urlencode:CACHE_PASSWORD)%@%env(CACHE_HOST)%/',
                'pools' => [
                    'app.shared_cache_pool' => [
                        'tags' => true,
                        'public' => true,
                        'adapters' => [
                            'cache.adapter.redis',
                            'cache.adapter.doctrine_dbal',
                        ],
                    ],
                    'cache.rate_limiter' => [
                        'adapter' => 'cache.adapter.redis',
                    ],
                    'cache.link_password_limiter' => [
                        'adapter' => 'cache.adapter.doctrine_dbal',
                    ],
                    'doctrine.system_cache_pool' => [
                        'adapter' => 'cache.system',
                    ],
                ],
            ],
        ],
    ],
]);
