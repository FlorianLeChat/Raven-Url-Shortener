<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Service;

use PHPUnit\Framework\TestCase;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Entity\Link;
use App\Tests\Mock\ReminderMailerSpy;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Service\ReminderEmailSetting;

/**
 * Tests of ReminderEmailSetting, on a link with an API key.
 *
 * @author Claude
 */
final class ReminderEmailSettingTest extends TestCase
{
    private Link $link;

    protected function setUp(): void
    {
        $this->link = new Link();
        $this->link->apiKey = new LinkApiKey();
    }

    public function testSetChangeAndRemoveReminderEmail(): void
    {
        $mailer = new ReminderMailerSpy();
        $setting = new ReminderEmailSetting($mailer);
        $apiKey = $this->link->apiKey;

        self::assertNull($setting->apply($this->link, null, 'fr'));

        $token = $setting->apply($this->link, ' owner@example.com ', 'fr');
        $setting->queueConfirmation($this->link, $token);
        $setting->queueConfirmation($this->link, null);

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        self::assertSame('owner@example.com', $apiKey->reminderEmail);
        self::assertSame('fr', $apiKey->reminderLocale);
        self::assertSame(SecretKey::hash($token), $apiKey->reminderToken);
        self::assertNotNull($apiKey->reminderRequestedAt);
        self::assertSame([[$apiKey, $token]], $mailer->confirmations);
        self::assertNull($setting->apply($this->link, 'owner@example.com', 'en'));
        self::assertSame('fr', $apiKey->reminderLocale);

        $setting->apply($this->link, '', 'en');

        self::assertNull($apiKey->reminderEmail);
        self::assertNull($apiKey->reminderToken);

        $queuedToken = SecretKey::hash($token);
        $joining = new ReminderEmailSetting(new ReminderMailerSpy(queuedToken: $queuedToken, canConfirm: false));

        self::assertNull($joining->apply($this->link, 'owner@example.com', 'en'));
        self::assertSame(SecretKey::hash($token), $apiKey->reminderToken);
    }

    public function testReminderEmailAlreadyConfirmedToday(): void
    {
        $setting = new ReminderEmailSetting(new ReminderMailerSpy(canConfirm: false));

        try {
            $setting->apply($this->link, 'owner@example.com', 'en');
            self::fail('A mailbox receives a second confirmation in a day.');
        } catch (ValidationFailed $exception) {
            self::assertSame('REMINDER_LIMITED_ERROR', $exception->violations['reminderEmail'][0]->code);
        }

        self::assertNull($this->link->apiKey->reminderEmail);
    }

    public function testReminderEmailWithoutMailer(): void
    {
        $setting = new ReminderEmailSetting(new ReminderMailerSpy(false));

        try {
            $setting->apply($this->link, 'owner@example.com', 'en');
            self::fail('An address is set while no email can be sent.');
        } catch (ValidationFailed $exception) {
            self::assertSame(['reminderEmail'], array_keys($exception->violations));
        }

        $this->link->apiKey = null;

        self::assertNull($setting->apply($this->link, 'owner@example.com', 'en'));
    }
}
