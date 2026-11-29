<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

/**
 * Twig only renders the emails (`templates/emails`): the API answers JSON.
 * @see https://symfony.com/doc/current/templates.html
 */
return App::config([
    'twig' => [
        'file_name_pattern' => ['*.twig'],
        'strict_variables' => true,
    ],
]);
