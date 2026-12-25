<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal to let the owner change a link or act on it while one of its reports waits for an administrator (see
 *  ReportSettings::$freezeLinks). Deleting the link would delete the report with it.
 *
 * @author Claude
 */
final class LinkFrozen extends LinkLocked
{
    public function __construct()
    {
        parent::__construct('frozen', translationDomain: 'link');
    }
}
