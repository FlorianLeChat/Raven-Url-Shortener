<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Enum;

/**
 * Family of the operating system a visitor reached a link from, without its version.
 *
 * @author Claude
 */
enum OperatingSystem: string
{
    case Android = 'android';
    case ChromeOs = 'chromeos';
    case Ios = 'ios';
    case Linux = 'linux';
    case MacOs = 'macos';
    case Windows = 'windows';
    case Other = 'other';
}
