<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of a test email while the settings of the instance hold no usable mail server (see
 *  SmtpSettings::canSend()).
 *
 * @author Claude
 */
final class MailServerNotConfigured extends Conflict
{
    public function __construct()
    {
        parent::__construct('mail_server_not_configured', translationDomain: 'instance');
    }
}
