<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Fixture;

use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Bundle\FixturesBundle\Fixture;

/**
 * Report filed against `link3`, the reported link of LinkFixture.
 *
 * @author Florian Trayon
 */
final class ReportFixture extends Fixture
{
    /**
     * Saves the report.
     *
     * @author Florian Trayon
     */
    public function load(ObjectManager $manager): void
    {
        $link = $this->getReference("link3", Link::class);

        $report = new Report();
        $report->email = 'johndoe@domain.com';
        $report->reason = 'Spam';
        $report->link = $link;

        $manager->persist($report);
        $manager->flush();
    }
}
