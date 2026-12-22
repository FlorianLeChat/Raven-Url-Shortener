<?php

declare(strict_types=1);

namespace App\Domain\Link\Enum;

/**
 * State the search of the administrators can narrow the links to (see SearchLinksService). A link may be in several
 *  of them at once, such as a trusted link protected by a password.
 * `expired` covers the two ends of a link a visitor is refused for: its expiration date has passed, or its visit
 *  limit is reached (see GetLinkDetailsService).
 *
 * @author Claude
 */
enum LinkState: string
{
    case Reported = 'reported';
    case Disabled = 'disabled';
    case Expired = 'expired';
    case Trusted = 'trusted';
    case PasswordProtected = 'protected';
}
