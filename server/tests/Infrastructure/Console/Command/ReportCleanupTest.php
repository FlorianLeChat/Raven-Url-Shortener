<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of the `app:reports-cleanup` command on the fixtures.
 */
final class ReportCleanupTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testExecute(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);
        $reviews = [
            'recent@domain.com' => [ReportStatus::Accepted, '-10 days'],
            'month@domain.com' => [ReportStatus::Rejected, '-40 days'],
            'year@domain.com' => [ReportStatus::Accepted, '-400 days']
        ];

        foreach ($reviews as $email => [$status, $reviewedAt]) {
            $report = new Report();
            $report->link = $link;
            $report->email = $email;
            $report->reason = 'Phishing page';
            $report->status = $status;
            $report->reviewedAt = new DateTimeImmutable($reviewedAt);

            $entityManager->persist($report);
        }

        $entityManager->flush();

        $tester = new CommandTester(new Application($kernel)->find('app:reports-cleanup'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString(
            '[OK] Deleted 1 reviewed report(s) and erased 1 reporter email(s).',
            $tester->getDisplay()
        );

        $entityManager->clear();

        $emails = array_map(
            static fn (Report $report) => $report->email,
            $entityManager->getRepository(Report::class)->findBy([], ['createdAt' => 'ASC'])
        );

        self::assertSame(['johndoe@domain.com', 'recent@domain.com', null], $emails);
    }
}
