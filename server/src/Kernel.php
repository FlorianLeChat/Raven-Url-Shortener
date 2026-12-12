<?php

declare(strict_types=1);

namespace App;

use LogicException;
use App\Infrastructure\Security\SecretBox;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Symfony kernel of the API.
 *
 * @author Florian Trayon
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * Boots the kernel, checks the CAPTCHA settings, hands the encryption key to EncryptedStringType,
     *  then sets the default time zone of PHP from the `TZ` environment variable.
     * `getenv()` only reads the real environment of the process, not the `.env` file loaded by Symfony:
     *  the Docker services therefore receive `TZ` from Compose. Without it, the time zone is `Europe/Paris`,
     *  the default of `.env`, so the logs of every process share one offset.
     * @throws LogicException When the CAPTCHA is enabled without `CAPTCHA_HMAC`, or `ENCRYPTION_KEY` is invalid.
     *
     * @author Florian Trayon
     */
    public function boot(): void
    {
        parent::boot();

        $this->checkCaptchaKey();
        $this->checkEncryptionKey();

        date_default_timezone_set(getenv('TZ') ?: 'Europe/Paris');
    }

    /**
     * Refuses to start with the CAPTCHA enabled but no `CAPTCHA_HMAC`: its challenges would be signed
     *  with an empty key, which anyone can reproduce.
     * @throws LogicException When `CAPTCHA_ENABLED` is set and `CAPTCHA_HMAC` is empty.
     */
    private function checkCaptchaKey(): void
    {
        $isEnabled = $this->getContainer()->getParameter('app.captcha_enabled') === true;
        $isMissingKey = $this->getContainer()->getParameter('app.captcha_hmac') === '';

        if ($isEnabled && $isMissingKey) {
            throw new LogicException('CAPTCHA_HMAC must be set when the CAPTCHA is enabled.');
        }
    }

    /**
     * Refuses to start with an `ENCRYPTION_KEY` that is not 32 bytes encoded in base64, then hands its box
     *  to EncryptedStringType. An empty key lets the kernel boot, as the Docker build does to warm the cache
     *  without any secret: the link secrets then cannot be stored, and `app:link-secrets-encrypt`, run by
     *  the `migration` service, stops the deployment.
     * @throws LogicException When `ENCRYPTION_KEY` is set but is not 32 bytes encoded in base64.
     */
    private function checkEncryptionKey(): void
    {
        $encodedKey = $this->getContainer()->getParameter('app.encryption_key');

        if ($encodedKey === '') {
            EncryptedStringType::useSecretBox(null);

            return;
        }

        $key = (string) base64_decode($encodedKey, true);

        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new LogicException('ENCRYPTION_KEY must be 32 random bytes encoded in base64.');
        }

        EncryptedStringType::useSecretBox(new SecretBox($key));
    }

    /**
     * Gives the Symfony environment of a value of `ENVIRONMENT`, read by `public/index.php` and `bin/console`.
     * Every deployment, the test one included, runs the `prod` environment; `phpunit` is the value of the
     *  automated tests, the only one that runs the `test` environment (SQLite, mocked HTTP client).
     * @throws LogicException When the value is none of `production`, `test`, `development` or `phpunit`.
     */
    public static function symfonyEnvironment(string $environment): string
    {
        return match ($environment) {
            'production', 'test' => 'prod',
            'development' => 'dev',
            'phpunit' => 'test',
            default => throw new LogicException(
                'ENVIRONMENT must be production, test, development or phpunit, not "' . $environment . '".'
            )
        };
    }

    /**
     * Writes the logs in `logs/` at the root of the project, mounted as a volume by the Docker services.
     *
     * @author Florian Trayon
     */
    public function getLogDir(): string
    {
        return $this->getProjectDir() . '/logs';
    }
}
