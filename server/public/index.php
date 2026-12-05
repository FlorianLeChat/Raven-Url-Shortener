<?php

declare(strict_types=1);

use App\Kernel;

require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return static function (array $context) {
    return new Kernel(Kernel::symfonyEnvironment($context['ENVIRONMENT']), (bool) $context['DEBUG']);
};
