<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

use App\Domain\Shared\DependencyFailed;

/**
 * Failure of a test email: the mail server refused it or could not be reached. The cause stays in the logs, since the
 *  answer of a mail server can name the account or the host.
 *
 * @author Claude
 */
final class MailServerFailed extends DependencyFailed
{
    public function __construct()
    {
        parent::__construct('mail_server_failed', translationDomain: 'instance');
    }
}
