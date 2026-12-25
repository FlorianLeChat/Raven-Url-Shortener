<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Trust\Entity\TrustRequest;
use App\Domain\Trust\Enum\TrustRequestStatus;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of the `app:trust-requests-cleanup` command on requests of `test1`.
 *
 * @author Claude
 */
final class TrustRequestCleanupTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testExecute(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);

        self::assertNotNull($link);

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->trustRequests->retentionDays = 200;
        });

        $reviews = [
            'Pending request' => [TrustRequestStatus::Pending, null],
            'Recent review' => [TrustRequestStatus::Rejected, '-190 days'],
            'Old review' => [TrustRequestStatus::Accepted, '-210 days']
        ];

        foreach ($reviews as $reason => [$status, $reviewedAt]) {
            $request = new TrustRequest($link, $reason);
            $request->status = $status;
            $request->reviewedAt = $reviewedAt !== null ? new DateTimeImmutable($reviewedAt) : null;

            $entityManager->persist($request);
        }

        $entityManager->flush();

        $tester = new CommandTester(new Application($kernel)->find('app:trust-requests-cleanup'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('[OK] Deleted 1 reviewed trust request(s).', $tester->getDisplay());

        $entityManager->clear();

        $reasons = array_map(
            static fn (TrustRequest $request): string => $request->reason,
            $entityManager->getRepository(TrustRequest::class)->findBy([], ['reason' => 'ASC'])
        );

        self::assertSame(['Pending request', 'Recent review'], $reasons);
    }
}
