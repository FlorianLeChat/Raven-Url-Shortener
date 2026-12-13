<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Enum;

/**
 * Family of the browser a visitor reached a link with, the only trace of its user agent the statistics keep.
 *
 * @author Claude
 */
enum Browser: string
{
    case Chrome = 'chrome';
    case Edge = 'edge';
    case Firefox = 'firefox';
    case Opera = 'opera';
    case Safari = 'safari';
    case Samsung = 'samsung';
    case Other = 'other';
}
