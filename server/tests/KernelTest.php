<?php

declare(strict_types=1);

namespace App\Tests;

use App\Kernel;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the Kernel settings applied at boot.
 */
final class KernelTest extends KernelTestCase
{
    public function testKernel(): void
    {
        $kernel = self::bootKernel();

        self::assertSame($kernel->getProjectDir() . '/logs', $kernel->getLogDir());
        self::assertSame((string) (getenv('TZ') ?: 'Europe/Paris'), date_default_timezone_get());
    }

    public function testSymfonyEnvironment(): void
    {
        self::assertSame('prod', Kernel::symfonyEnvironment('production'));
        self::assertSame('prod', Kernel::symfonyEnvironment('test'));
        self::assertSame('dev', Kernel::symfonyEnvironment('development'));
        self::assertSame('test', Kernel::symfonyEnvironment('phpunit'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ENVIRONMENT must be production, test, development or phpunit, not "prod".');

        Kernel::symfonyEnvironment('prod');
    }

    public function testCaptchaWithoutKey(): void
    {
        $_SERVER['CAPTCHA_ENABLED'] = $_ENV['CAPTCHA_ENABLED'] = 'true';

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('CAPTCHA_HMAC must be set when the CAPTCHA is enabled.');

        try {
            self::bootKernel();
        } finally {
            $_SERVER['CAPTCHA_ENABLED'] = $_ENV['CAPTCHA_ENABLED'] = 'false';
        }
    }

    public function testInvalidEncryptionKey(): void
    {
        $key = $_ENV['ENCRYPTION_KEY'];
        $_SERVER['ENCRYPTION_KEY'] = $_ENV['ENCRYPTION_KEY'] = base64_encode('too short');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ENCRYPTION_KEY must be 32 random bytes encoded in base64.');

        try {
            self::bootKernel();
        } finally {
            $_SERVER['ENCRYPTION_KEY'] = $_ENV['ENCRYPTION_KEY'] = $key;
        }
    }
}
