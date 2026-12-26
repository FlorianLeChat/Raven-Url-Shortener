<?php

declare(strict_types=1);

namespace App\Domain\Report\ValueObject;

use App\Domain\Report\Entity\Report;

/**
 * Report listed to the administrators, with every visit the statistics keep of its link, which tells how many visitors a
 *  harmful page may have reached.
 *
 * @author Claude
 */
final readonly class ListedReport
{
    public function __construct(
        public Report $report,
        public int $totalVisits
    ) {
    }
}
