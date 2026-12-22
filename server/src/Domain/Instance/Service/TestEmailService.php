<?php

declare(strict_types=1);

namespace App\Domain\Instance\Service;

use App\Domain\Instance\Port\TestMailer;
use App\Domain\Instance\Exception\MailServerFailed;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Domain\Instance\Exception\MailServerNotConfigured;

/**
 * Tries the mail server saved in the settings of the instance, read at each test, by sending an email through it.
 *  Reserved to the administrators (see AdminRouteListener).
 *
 * @author Claude
 */
final readonly class TestEmailService
{
    public function __construct(
        private InstanceSettingsRepository $repository,
        private TestMailer $mailer
    ) {
    }

    /**
     * Sends the test email to the address, in the language given.
     *
     * @throws MailServerNotConfigured When the mail server is turned off, or has no host or no account.
     * @throws MailServerFailed When the mail server refuses the email or cannot be reached.
     *
     * @author Claude
     */
    public function sendTestEmail(string $email, string $locale): void
    {
        if (!$this->repository->get()->smtp->canSend()) {
            throw new MailServerNotConfigured();
        }

        $this->mailer->send($email, $locale);
    }
}
