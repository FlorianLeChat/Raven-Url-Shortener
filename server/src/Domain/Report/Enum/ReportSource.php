<?php

declare(strict_types=1);

namespace App\Domain\Report\Enum;

/**
 * Who filed a report: a visitor, or the daily check of the target URLs with Google Safe Browsing (see LinkThreatScan).
 *
 * @author Claude
 */
enum ReportSource: string
{
    case Visitor = 'visitor';
    case SafeBrowsing = 'safe_browsing';
}
