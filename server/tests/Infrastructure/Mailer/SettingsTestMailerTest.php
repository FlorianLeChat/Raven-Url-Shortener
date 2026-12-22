<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Mailer;

use Monolog\Logger;
use App\Tests\TestHelperTrait;
use Monolog\Handler\TestHandler;
use Symfony\Component\Mime\Email;
use App\Infrastructure\Mailer\EmailRenderer;
use App\Infrastructure\Mailer\SettingsTestMailer;
use App\Domain\Instance\Exception\MailServerFailed;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Tests of SettingsTestMailer with the translator and the templates of the container, and a transport double.
 *
 * @author Claude
 */
final class SettingsTestMailerTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testSend(): void
    {
        self::loadFixtures(self::bootKernel()->getProjectDir());
        self::changeSmtp(true);

        $emails = [];
        $handler = new TestHandler();
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturnCallback(static function (Email $email) use (&$emails): null {
            $emails[] = $email;

            return count($emails) <= 2 ? null : throw new TransportException('Connection refused');
        });

        $mailer = new SettingsTestMailer(
            new Logger('app', [$handler]),
            self::getContainer()->get(EmailRenderer::class),
            $transport,
            self::getContainer()->get(TranslatorInterface::class)
        );

        $mailer->send('jane.doe@domain.com', 'en');
        $mailer->send('jane.doe@domain.com', 'fr');

        $html = (string) $emails[0]->getHtmlBody();

        self::assertSame('admin@domain.com', $emails[0]->getFrom()[0]->getAddress());
        self::assertSame('[DEV] Test of the mail server', $emails[0]->getSubject());
        self::assertStringContainsString('<html lang="en">', $html);
        self::assertStringContainsString('The mail server works', $html);
        self::assertSame(1, substr_count($html, '<a '));
        self::assertStringContainsString('src="cid:raven.png"', $html);
        self::assertStringContainsString('Sent on: ', (string) $emails[0]->getTextBody());
        self::assertMatchesRegularExpression('/Envoyé le\h:\h\d/u', (string) $emails[1]->getTextBody());
        self::assertFalse($handler->hasWarningRecords());

        try {
            $mailer->send('jane.doe@domain.com', 'en');
            self::fail('A refused test email must be reported.');
        } catch (MailServerFailed $exception) {
            self::assertStringNotContainsString('Connection refused', $exception->getMessage());
        }

        self::assertSame('Connection refused', $handler->getRecords()[0]->context['message']);
        self::assertTrue($handler->hasWarningRecords());
    }
}
