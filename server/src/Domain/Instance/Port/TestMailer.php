<?php

declare(strict_types=1);

namespace App\Domain\Instance\Port;

use App\Domain\Instance\Exception\MailServerFailed;

/**
 * Sends the test email of the mail server.
 *
 * @author Claude
 */
interface TestMailer
{
    /**
     * Sends the test email at once through the mail server of the settings of the instance.
     *
     * @param string $locale Language of the email.
     * @throws MailServerFailed When the mail server refuses the email or cannot be reached.
     *
     * @author Claude
     */
    public function send(string $email, string $locale): void;
}
