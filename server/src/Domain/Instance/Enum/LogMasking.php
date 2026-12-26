<?php

declare(strict_types=1);

namespace App\Domain\Instance\Enum;

/**
 * How much of the personal data the logs of a request hide. Whatever the choice, a password, a key or another secret
 *  stays masked, and so does the address of a webhook, which often carries one.
 *
 * @author Claude
 */
enum LogMasking: string
{
    /**
     * Email addresses partially masked, other addresses reduced to their host.
     *
     * @author Claude
     */
    case Full = 'full';

    /**
     * Email addresses in clear, other addresses reduced to their host.
     *
     * @author Claude
     */
    case Partial = 'partial';

    /**
     * Email, IP and web addresses in clear.
     *
     * @author Claude
     */
    case None = 'none';
}
