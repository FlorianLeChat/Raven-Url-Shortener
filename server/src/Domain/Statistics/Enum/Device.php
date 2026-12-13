<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Enum;

/**
 * Kind of device a visitor reached a link from. A robot announcing itself in its user agent is a device of its own,
 *  so the creator tells its visits from those of people.
 *
 * @author Claude
 */
enum Device: string
{
    case Bot = 'bot';
    case Desktop = 'desktop';
    case Mobile = 'mobile';
    case Tablet = 'tablet';
}
