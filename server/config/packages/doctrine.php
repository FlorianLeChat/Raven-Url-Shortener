<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Infrastructure\Doctrine\EncryptedStringType;

/**
 * In production, the mapping metadata keeps the default cache of DoctrineBundle, a PHP file warmed in the build
 *  directory, and the DQL to SQL cache uses the system pool: both are rebuilt with each image. Stored in Valkey,
 *  which outlives a deployment under the same namespace, they would describe the entities of the previous version.
 * Only the query results go to the shared pool.
 * An action receives a link through the `#[MapEntity]` expression of LinkRepository::FIND_BY_IDENTIFIER, from
 *  the `{identifier}` of its route, and another entity through its `{id}`, never through guessed criteria.
 * The logging of DoctrineBundle is off: it writes the parameters in clear. QueryLogMiddleware writes the SQL log.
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
                    'profiling_collect_backtrace' => param('kernel.debug'),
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
                            'dir' => '%kernel.project_dir%/src/Domain/Entity',
                            'alias' => 'App',
                            'prefix' => 'App\\Domain\\Entity',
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
                            'pool' => 'doctrine.system_cache_pool',
                        ],
                        'result_cache_driver' => [
                            'type' => 'pool',
                            'pool' => 'app.shared_cache_pool',
                        ],
                    ],
                ],
            ],
        ],
    ],
]);
