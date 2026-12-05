<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

/**
 * The constructor extractor reads the types of the promoted constructor parameters, which the serializer
 *  uses to denormalize the request bodies into the DTOs of `#[MapRequestPayload]`.
 *
 * @see https://symfony.com/doc/current/components/property_info.html
 */
return App::config([
    'framework' => [
        'property_info' => [
            'with_constructor_extractor' => true,
        ],
    ],
]);
