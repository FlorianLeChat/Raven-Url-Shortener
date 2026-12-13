<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Shared\Caller;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Link\Enum\MaxVisitsAction;
use App\Domain\Statistics\ValueObject\Visitor;
use App\Domain\Link\Exception\MaxVisitsReached;
use App\Domain\Link\Service\GetLinkDetailsService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of GetLinkDetailsService on the fixtures, for the cases no request can order: a visit counted by another
 *  request between the read of the link and its own count.
 */
final class GetLinkDetailsServiceTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testGetLinkDetailsWithConcurrentLastVisit(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);
        $link->maxVisits = 1;
        $link->maxVisitsAction = MaxVisitsAction::Expire;
        $link->visitedAt = new DateTimeImmutable('-2 days');
        $entityManager->flush();

        $entityManager->getConnection()->executeStatement('UPDATE link SET visits = 1');

        $this->expectException(MaxVisitsReached::class);

        self::getContainer()->get(GetLinkDetailsService::class)->getLinkDetails(new Caller(), $link, new Visitor());
    }
}
