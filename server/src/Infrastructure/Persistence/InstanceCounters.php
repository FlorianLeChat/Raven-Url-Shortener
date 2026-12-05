<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Link\Entity\LinkWebhook;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\Common\Collections\Criteria;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Domain\AccessKey\Entity\AccessKey;

/**
 * Counts what the instance holds, for the administrator (see StatusCommand): one `COUNT` query per counter,
 *  except the active access keys, few enough to be read and filtered.
 */
final readonly class InstanceCounters
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Counts the entities matching the criteria.
     *
     * @param class-string $entityClass
     */
    private function count(string $entityClass, Criteria $criteria): int
    {
        return $this->entityManager->getRepository($entityClass)->matching($criteria)->count();
    }

    /**
     * Counts the links created since the date.
     */
    private function countLinksSince(DateTimeImmutable $date): int
    {
        $criteria = Criteria::create(true)->where(Criteria::expr()->gte('createdAt', $date));

        return $this->count(Link::class, $criteria);
    }

    /**
     * Counts the links holding a field set to a value.
     */
    private function countLinks(string $field, bool $value): int
    {
        return $this->count(Link::class, Criteria::create(true)->where(Criteria::expr()->eq($field, $value)));
    }

    /**
     * Counts the links, the reports, the access keys and the destinations, by label.
     *
     * @return array<string, int>
     */
    public function getCounters(): array
    {
        $expr = Criteria::expr();
        $disabledFilter = Criteria::create(true)->where($expr->gte('failures', LinkWebhook::MAX_FAILURES));
        $pendingFilter = Criteria::create(true)->where($expr->eq('status', ReportStatus::Pending->value));
        $accessKeys = $this->entityManager->getRepository(AccessKey::class)->findAll();

        return [
            'links' => $this->count(Link::class, Criteria::create(true)),
            'links disabled' => $this->countLinks('enabled', false),
            'links reported' => $this->countLinks('reported', true),
            'links trusted' => $this->countLinks('trusted', true),
            'links created in 24 hours' => $this->countLinksSince(new DateTimeImmutable('-1 day')),
            'links created in 7 days' => $this->countLinksSince(new DateTimeImmutable('-7 days')),
            'reports pending' => $this->count(Report::class, $pendingFilter),
            'access keys active' => count(array_filter($accessKeys, static fn (AccessKey $key) => $key->isActive())),
            'destinations disabled' => $this->count(LinkWebhook::class, $disabledFilter)
                + $this->count(LinkMqttBroker::class, $disabledFilter)
        ];
    }
}
