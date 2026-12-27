<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

/**
 * The Redis adapter of each chain connects through `default_redis_provider`. The application cache (`cache.app`, stored
 *  in `cache.valkey_with_database_fallback`) and the state of the rate limiters are written to Valkey, then to the
 *  database, and read from the database when Valkey is down or lost them: the limits keep counting, at the cost of a
 *  database write for each request they count (see `config/packages/rate_limiter.php`). The limiters of the link
 *  passwords keep their state in the database alone.
 *  The database keeps expired items until `cache:pool:prune` deletes them, every day (see RavenScheduleProvider).
 * The cache gives up on a connection or an answer of Valkey after 3 seconds. By default, a connection alone may take
 *  30: a Valkey that hangs would block each request, which the database can serve.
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
                'app' => 'cache.valkey_with_database_fallback',
                'system' => 'cache.adapter.system',
                'default_redis_provider' => 'redis://'
                    . '%env(urlencode:CACHE_USERNAME)%:%env(urlencode:CACHE_PASSWORD)%@%env(CACHE_HOST)%/'
                    . '?timeout=3&read_timeout=3',
                'pools' => [
                    'cache.valkey_with_database_fallback' => [
                        'adapters' => [
                            'cache.adapter.redis',
                            'cache.adapter.doctrine_dbal',
                        ],
                    ],
                    'cache.rate_limiter' => [
                        'adapters' => [
                            'cache.adapter.redis',
                            'cache.adapter.doctrine_dbal',
                        ],
                    ],
                    'cache.link_password_limiter' => [
                        'adapter' => 'cache.adapter.doctrine_dbal',
                    ],
                    'cache.doctrine_query' => [
                        'adapter' => 'cache.system',
                    ],
                ],
            ],
        ],
    ],
]);
