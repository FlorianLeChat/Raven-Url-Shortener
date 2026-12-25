<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use App\Domain\Link\Entity\Link;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\Trust\Entity\TrustRequest;
use Doctrine\Persistence\ManagerRegistry;
use App\Domain\Trust\Enum\TrustRequestStatus;
use App\Domain\Trust\Port\TrustRequestRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Doctrine storage of the trust requests.
 *
 * @extends ServiceEntityRepository<TrustRequest>
 *
 * @author Claude
 */
final class DoctrineTrustRequestRepository extends ServiceEntityRepository implements TrustRequestRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TrustRequest::class);
    }

    public function hasPending(Link $link): bool
    {
        return $this->count(['link' => $link, 'status' => TrustRequestStatus::Pending]) > 0;
    }

    public function findLatest(Link $link): ?TrustRequest
    {
        return $this->findOneBy(['link' => $link], ['createdAt' => 'DESC']);
    }

    /**
     * Loads the link of each request in the same query, since the list describes it, with its API key, webhook and
     *  broker, which Doctrine would otherwise query for each link.
     *
     * @author Claude
     */
    public function findByStatus(?TrustRequestStatus $status, int $offset, int $limit): array
    {
        $query = $this->createQueryBuilder('request')
            ->addSelect('link', 'apiKey', 'webhook', 'broker')
            ->join('request.link', 'link')
            ->leftJoin('link.apiKey', 'apiKey')
            ->leftJoin('apiKey.webhook', 'webhook')
            ->leftJoin('apiKey.mqttBroker', 'broker')
            ->orderBy('request.createdAt', 'ASC')
            ->addOrderBy('request.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if ($status !== null) {
            $query->where('request.status = :status')->setParameter('status', $status->value);
        }

        /** @var TrustRequest[] */
        return $query->getQuery()->getResult();
    }

    /**
     * @author Claude
     */
    public function countByStatus(?TrustRequestStatus $status): int
    {
        return $this->count($status !== null ? ['status' => $status] : []);
    }

    /**
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function save(TrustRequest $request): void
    {
        $this->getEntityManager()->persist($request);
        $this->getEntityManager()->flush();
    }
}
