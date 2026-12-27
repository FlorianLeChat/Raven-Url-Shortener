<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use App\Domain\Instance\Enum\SmtpTls;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Dsn;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportFactoryInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Transport of the mailer sending through the mail server of the settings of the instance (see SmtpSettings): each
 *  email opens an SMTP connection with the current settings, so a change of the administrator applies to the next
 *  email, in the API as in the `worker` service, without a restart. The settings say how the
 *  connection is encrypted (see SmtpTls).
 * It keeps no connection between emails: a FrankenPHP worker or a Messenger worker reuses the service.
 * A silent mail server is given up after TIMEOUT: the administrator waits for the test email during the request
 *  (see SettingsTestMailer).
 *
 * @author Claude
 */
final readonly class SettingsTransport implements TransportInterface
{
    /**
     * Seconds the connection, then each answer of the mail server, may take. PHP waits for 60 by default.
     *
     * @author Claude
     */
    public const int TIMEOUT = 15;

    /**
     * @param TransportFactoryInterface $smtpFactory Factory of the SMTP transports of the mailer
     *  (`mailer.transport_factory.smtp`).
     */
    public function __construct(
        private InstanceSettingsRepository $settings,
        private TransportFactoryInterface $smtpFactory
    ) {
    }

    /**
     * Sends the email through the mail server of the settings.
     *
     * @throws TransportExceptionInterface When SMTP is turned off, or when the server refuses or cannot be reached.
     *
     * @author Claude
     */
    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $smtp = $this->settings->get()->smtp;

        if (!$smtp->canSend()) {
            throw new TransportException('SMTP is turned off in the settings of the instance.');
        }

        $scheme = $smtp->tls === SmtpTls::Implicit ? 'smtps' : 'smtp';
        $options = ['require_tls' => $smtp->tls !== SmtpTls::Optional];
        $dsn = new Dsn($scheme, $smtp->host, $smtp->username, $smtp->password, $smtp->port, $options);

        $transport = $this->smtpFactory->create($dsn);
        $stream = $transport instanceof SmtpTransport ? $transport->getStream() : null;

        if ($stream instanceof SocketStream) {
            $stream->setTimeout(self::TIMEOUT);
        }

        return $transport->send($message, $envelope);
    }

    /**
     * Names the transport in the logs of the mailer, without any setting.
     *
     * @author Claude
     */
    public function __toString(): string
    {
        return SettingsTransportFactory::SCHEME . '://settings';
    }
}
