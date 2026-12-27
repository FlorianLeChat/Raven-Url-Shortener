<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * In production, the mapping metadata keeps the default cache of DoctrineBundle, a PHP file warmed in the build
 *  directory, and the DQL to SQL cache uses the system cache: both are rebuilt with each image. Stored in Valkey,
 *  which outlives a deployment under the same namespace, they would describe the entities of the previous version.
 * An action receives a link through LinkValueResolver, from the `{identifier}` of its route, and another entity
 *  through its `{id}`, never through guessed criteria.
 * The logging of DoctrineBundle is off: it writes the parameters in clear. QueryLogMiddleware writes the SQL log.
 * Its profiling is off too: no profiler reads the queries, and their backtraces would fill the memory of the tests.
 * The `encrypted_string` type stores the link secrets encrypted (see EncryptedStringType).
 * The credentials of the URL are encoded, so a username or a password may hold `@`, `:` or `/`.
 *
 * @see https://symfony.com/doc/current/doctrine.html
 */
return App::config([
    'doctrine' => [
        'dbal' => [
            'types' => [
                EncryptedStringType::NAME => EncryptedStringType::class,
            ],
            'connections' => [
                'default' => [
                    'url' => '%env(DATABASE_TYPE)%://'
                        . '%env(urlencode:DATABASE_USERNAME)%:%env(urlencode:DATABASE_PASSWORD)%'
                        . '@%env(DATABASE_HOST)%:%env(DATABASE_PORT)%/%env(DATABASE_NAME)%',
                    'server_version' => '%env(DATABASE_VERSION)%',
                    'logging' => false,
                    'profiling' => false,
                ],
            ],
        ],
        'orm' => [
            'controller_resolver' => [
                'auto_mapping' => false,
            ],
            'enable_native_lazy_objects' => true,
            'entity_managers' => [
                'default' => [
                    'auto_mapping' => true,
                    'naming_strategy' => 'doctrine.orm.naming_strategy.underscore_number_aware',
                    'validate_xml_mapping' => true,
                    'mappings' => [
                        'App' => [
                            'dir' => '%kernel.project_dir%/src/Domain',
                            'alias' => 'App',
                            'prefix' => 'App\\Domain',
                        ],
                    ],
                ],
            ],
        ],
    ],
    'when@test' => [
        'doctrine' => [
            'dbal' => [
                'connections' => [
                    'default' => [
                        'url' => 'sqlite:///%kernel.project_dir%/var/data.db',
                        'dbname_suffix' => '_test' . env('TEST_TOKEN')->default(''),
                    ],
                ],
            ],
        ],
    ],
    'when@prod' => [
        'doctrine' => [
            'orm' => [
                'entity_managers' => [
                    'default' => [
                        'query_cache_driver' => [
                            'type' => 'pool',
                            'pool' => 'cache.doctrine_query',
                        ],
                    ],
                ],
            ],
        ],
    ],
]);
