<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Mailer;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Email;
use App\Domain\Instance\Enum\SmtpTls;
use Symfony\Component\Mailer\Transport\Dsn;
use App\Infrastructure\Mailer\SettingsTransport;
use Symfony\Component\Mime\Exception\LogicException;
use Symfony\Component\Mailer\Transport\NullTransport;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use App\Infrastructure\Mailer\SettingsTransportFactory;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportFactoryInterface;
use Symfony\Component\Mailer\Exception\UnsupportedSchemeException;

/**
 * Tests of SettingsTransportFactory and SettingsTransport: the mail server is read from the settings of the instance
 *  at each email.
 *
 * @author Claude
 */
final class SettingsTransportTest extends TestCase
{
    public function testSend(): void
    {
        $settings = new InMemoryInstanceSettingsRepository();
        $dsns = [];

        $smtpFactory = $this->createStub(TransportFactoryInterface::class);
        $smtpFactory->method('create')->willReturnCallback(static function (Dsn $dsn) use (&$dsns): NullTransport {
            $dsns[] = $dsn;

            return new NullTransport();
        });

        $factory = new SettingsTransportFactory($settings, $smtpFactory);
        $transport = $factory->create(new Dsn('raven', 'default'));
        $email = new Email()->from('raven@example.com')->to('jane.doe@example.com')->text('Hello');

        self::assertFalse($factory->supports(new Dsn('smtp', 'localhost')));
        self::assertInstanceOf(SettingsTransport::class, $transport);
        self::assertSame('raven://settings', (string) $transport);

        try {
            $transport->send($email);
            self::fail('A turned off SMTP sends nothing.');
        } catch (TransportException $exception) {
            self::assertSame('SMTP is turned off in the settings of the instance.', $exception->getMessage());
        }

        $settings->settings->smtp->enabled = true;
        $settings->settings->smtp->host = 'smtp.example.com';
        $settings->settings->smtp->port = 465;
        $settings->settings->smtp->username = 'raven@example.com';
        $settings->settings->smtp->password = 'smtp-password';

        self::assertNotNull($transport->send($email));
        self::assertSame('smtp.example.com', $dsns[0]->getHost());
        self::assertSame(465, $dsns[0]->getPort());
        self::assertSame('raven@example.com', $dsns[0]->getUser());
        self::assertSame('smtp-password', $dsns[0]->getPassword());
        self::assertSame('smtp', $dsns[0]->getScheme());

        $settings->settings->smtp->tls = SmtpTls::Implicit;
        $transport->send($email);

        self::assertSame('smtps', $dsns[1]->getScheme());
        self::assertTrue($dsns[0]->getBooleanOption('require_tls'));

        $settings->settings->smtp->tls = SmtpTls::Optional;
        $transport->send($email);

        self::assertFalse($dsns[2]->getBooleanOption('require_tls'));

        $this->expectException(UnsupportedSchemeException::class);

        $factory->create(new Dsn('smtp', 'localhost'));
    }

    /**
     * The email has no recipient, so the transport refuses it before it opens the connection.
     */
    public function testTimeout(): void
    {
        $settings = new InMemoryInstanceSettingsRepository();
        $settings->settings->smtp->enabled = true;
        $settings->settings->smtp->host = 'smtp.example.com';
        $settings->settings->smtp->username = 'raven@example.com';

        $smtpTransport = new EsmtpTransport('smtp.example.com', 587);
        $smtpFactory = $this->createStub(TransportFactoryInterface::class);
        $smtpFactory->method('create')->willReturn($smtpTransport);

        try {
            new SettingsTransport($settings, $smtpFactory)->send(new Email()->text('Hello'));
            self::fail('An email without recipient cannot be sent.');
        } catch (LogicException) {
            $stream = $smtpTransport->getStream();

            self::assertInstanceOf(SocketStream::class, $stream);
            self::assertSame((float) SettingsTransport::TIMEOUT, $stream->getTimeout());
        }
    }
}
