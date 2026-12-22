<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use DateTimeImmutable;
use IntlDateFormatter;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Address;
use App\Domain\Instance\Port\TestMailer;
use App\Domain\Instance\Exception\MailServerFailed;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Mailer\Exception\ExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Sends the test email of the mail server, the `test_email` template pair (see EmailRenderer), during the request: the
 *  administrator waits for the answer of the server. It goes straight to the transport of the mailer (see
 *  SettingsTransport) rather than through the Messenger bus, which would hand the email to a queue as soon as emails
 *  are routed to one, and hide the failure.
 *
 * @author Claude
 */
final readonly class SettingsTestMailer implements TestMailer
{
    public function __construct(
        private LoggerInterface $logger,
        private EmailRenderer $renderer,
        private TransportInterface $transport,
        private TranslatorInterface $translator
    ) {
    }

    /**
     * The failure is logged with the answer of the server, which never holds the password.
     *
     * @throws MailServerFailed When the mail server refuses the email or cannot be reached.
     *
     * @author Claude
     */
    public function send(string $email, string $locale): void
    {
        $subject = $this->translator->trans('test_email.subject', domain: 'emails', locale: $locale);
        $dateFormatter = new IntlDateFormatter($locale, IntlDateFormatter::LONG, IntlDateFormatter::SHORT);
        $message = $this->renderer->create(new Address($email), $subject, 'test_email', [
            'locale' => $locale,
            'sent_on' => (string) $dateFormatter->format(new DateTimeImmutable())
        ]);

        try {
            $this->transport->send($message);
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('The mail server did not accept the test email: {message}', [
                'message' => $exception->getMessage()
            ]);

            throw new MailServerFailed();
        }
    }
}
