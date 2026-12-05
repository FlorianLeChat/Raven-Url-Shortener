<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    new Dotenv('ENVIRONMENT', 'DEBUG')->bootEnv(dirname(__DIR__) . '/.env', 'development', ['phpunit']);
}

if ($_SERVER['DEBUG']) {
    umask(0000);
}
