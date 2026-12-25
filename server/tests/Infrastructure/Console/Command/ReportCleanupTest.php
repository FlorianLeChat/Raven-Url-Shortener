<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the `app:reports-cleanup` command on the fixtures.
 */
final class ReportCleanupTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * Runs the cleanup on a pending report and three others reviewed 10, 40 and 400 days ago.
     *
     * @return array<int, ?string> Email addresses of the reports left, `null` for an erased one.
     *
     * @author Claude
     */
    private static function cleanUp(string $message, ?callable $change = null): array
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        if ($change !== null) {
            self::changeSettings($change);
        }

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
        self::assertStringContainsString($message, $tester->getDisplay());

        $entityManager->clear();

        return array_map(
            static fn (Report $report) => $report->email,
            $entityManager->getRepository(Report::class)->findBy([], ['createdAt' => 'ASC'])
        );
    }

    public function testExecute(): void
    {
        self::assertSame(
            ['johndoe@domain.com', 'recent@domain.com', null],
            self::cleanUp('[OK] Deleted 1 reviewed report(s) and erased 1 reporter email(s).')
        );
    }

    public function testRetentionOfTheInstance(): void
    {
        $change = static function (InstanceSettings $settings): void {
            $settings->links->reports->emailDays = 5;
            $settings->links->reports->retentionDays = 30;
        };

        self::assertSame(
            ['johndoe@domain.com', null],
            self::cleanUp('[OK] Deleted 2 reviewed report(s) and erased 1 reporter email(s).', $change)
        );
    }
}
