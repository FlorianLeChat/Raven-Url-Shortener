<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Enum;

/**
 * Property of the visits the statistics break their count down by, named as the field of VisitCount holding it.
 *
 * @author Claude
 */
enum VisitDimension: string
{
    case Browser = 'browser';
    case Device = 'device';
    case OperatingSystem = 'operatingSystem';
    case ReferrerHost = 'referrerHost';
}
