<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Logging;

use Monolog\Level;
use RuntimeException;
use Monolog\LogRecord;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;
use App\Infrastructure\Deployment;
use Symfony\Component\Mailer\MailerInterface;
use App\Infrastructure\Logging\CriticalAlertHandler;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;

/**
 * Tests of CriticalAlertHandler: no alert while SMTP is off, an alert to the account of the mail server once it is
 *  on, and never an exception when the mailer fails.
 *
 * @author Claude
 */
final class CriticalAlertHandlerTest extends TestCase
{
    /**
     * Creates a critical record with a message on two lines.
     *
     * @author Claude
     */
    private function createRecord(): LogRecord
    {
        return new LogRecord(new DateTimeImmutable(), 'app', Level::Critical, "Database down\nat startup");
    }

    public function testSendAlert(): void
    {
        $settings = new InMemoryInstanceSettingsRepository();
        $emails = [];

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->exactly(2))->method('send')->willReturnCallback(
            static function (Email $email) use (&$emails): void {
                $emails[] = $email;

                if (count($emails) > 1) {
                    throw new RuntimeException('Mail server unreachable');
                }
            }
        );

        $handler = new CriticalAlertHandler($mailer, new Deployment('production', '1.4.0'), $settings);
        $handler->handle($this->createRecord());

        $settings->settings->smtp->enabled = true;
        $settings->settings->smtp->host = 'smtp.example.com';
        $settings->settings->smtp->username = 'raven@example.com';

        $handler->handle($this->createRecord());
        $handler->handle($this->createRecord());

        self::assertCount(2, $emails);
        self::assertSame('raven@example.com', $emails[0]->getTo()[0]->getAddress());
        self::assertSame('Raven Url Shortener', $emails[0]->getFrom()[0]->getName());
        self::assertSame('[production] An Error Occurred! Database down at startup', $emails[0]->getSubject());
        self::assertStringContainsString('Database down', (string) $emails[0]->getHtmlBody());
    }
}
