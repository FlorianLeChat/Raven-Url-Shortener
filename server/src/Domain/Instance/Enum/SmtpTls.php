<?php

declare(strict_types=1);

namespace App\Domain\Instance\Enum;

/**
 * How the connection to the mail server is encrypted (see SmtpSettings).
 *
 * @author Claude
 */
enum SmtpTls: string
{
    /**
     * STARTTLS when the server offers it, no encryption otherwise, for a relay without TLS. Whoever hides the offer on
     *  the way reads the password and the emails.
     *
     * @author Claude
     */
    case Optional = 'optional';

    /**
     * STARTTLS, usually on port 587: a server that does not offer it gets nothing.
     *
     * @author Claude
     */
    case Explicit = 'explicit';

    /**
     * TLS from the first byte, usually on port 465.
     *
     * @author Claude
     */
    case Implicit = 'implicit';
}
