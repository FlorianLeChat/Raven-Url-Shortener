<?php

declare(strict_types=1);

namespace App\Tests\Domain\Instance\Entity;

use PHPUnit\Framework\TestCase;
use App\Domain\Instance\Entity\CaptchaSettings;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Instance\ValueObject\InstanceSettingsUpdate;

/**
 * Tests of the settings a new instance starts with.
 *
 * @author Claude
 */
final class InstanceSettingsTest extends TestCase
{
    public function testDefaults(): void
    {
        $settings = new InstanceSettings();

        self::assertTrue($settings->rateLimits->enabled);
        self::assertFalse($settings->captcha->isActive());

        $settings->apply(new InstanceSettingsUpdate());
        $hmacKey = $settings->captcha->hmacKey;

        self::assertTrue($settings->captcha->isActive());

        $settings->apply(new InstanceSettingsUpdate());

        self::assertSame($hmacKey, $settings->captcha->hmacKey);
    }

    public function testCaptchaTurnedOffAtSetup(): void
    {
        $update = new InstanceSettingsUpdate();
        $update->captcha = new CaptchaSettings();
        $update->captcha->enabled = false;

        $settings = new InstanceSettings();
        $settings->apply($update);

        self::assertFalse($settings->captcha->isActive());
        self::assertNull($settings->captcha->hmacKey);
    }
}
