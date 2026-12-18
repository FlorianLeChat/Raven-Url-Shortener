<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Throwable;
use Monolog\Level;
use Monolog\LogRecord;
use Monolog\Handler\MailHandler;
use Symfony\Component\Mime\Email;
use App\Infrastructure\Deployment;
use Symfony\Component\Mime\Address;
use Monolog\Formatter\HtmlFormatter;
use App\Infrastructure\Mailer\EmailRenderer;
use Symfony\Component\Mailer\MailerInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Emails the administrator the records of a request that logged a `critical` one, in production (see
 *  `config/packages/monolog.php`): the account of the mail server sends the alert to itself (see SmtpSettings), and
 *  the subject names the deployment and the message of the highest record.
 * The settings are read when the alert goes out. A log handler must never throw: when SMTP is turned off, or when the
 *  database holding the settings or the mail server cannot be reached, no alert is sent, and the records stay in the
 *  log file.
 *
 * @author Claude
 */
final class CriticalAlertHandler extends MailHandler
{
    /**
     * Line breaks a message may hold, which a subject cannot.
     *
     * @author Claude
     */
    private const array LINE_BREAKS = ["\r\n", "\r", "\n"];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly Deployment $deployment,
        private readonly InstanceSettingsRepository $settings
    ) {
        parent::__construct(Level::Info);

        $this->setFormatter(new HtmlFormatter());
    }

    /**
     * Builds the alert and sends it when SMTP is on.
     *
     * @param non-empty-array<LogRecord> $records
     *
     * @author Claude
     */
    protected function send(string $content, array $records): void
    {
        try {
            $smtp = $this->settings->get()->smtp;

            if (!$smtp->canSend()) {
                return;
            }

            $message = str_replace(self::LINE_BREAKS, ' ', $this->getHighestRecord($records)->message);
            $subject = sprintf('[%s] An Error Occurred! %s', $this->deployment->environment, $message);

            $this->mailer->send(new Email()
                ->from(new Address($smtp->username, EmailRenderer::SENDER_NAME))
                ->to($smtp->username)
                ->subject($subject)
                ->html($content));
        } catch (Throwable) {
            return;
        }
    }
}
