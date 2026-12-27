<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use Psr\Cache\InvalidArgumentException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use App\Infrastructure\Messaging\LinkEventNotifier;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use App\Infrastructure\Persistence\Repository\LinkKeysJoin;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use App\Infrastructure\Persistence\Repository\DoctrineLinkRepository;

/**
 * Hourly task sending `link.expiring` for the links expiring within a day, and `link.expired` for those
 *  whose expiration date has passed since the cleanup last ran (see OutdatedShortcutCleanup).
 * The cache remembers each event sent for a link and its expiration date, so none is sent twice while a new
 *  date gets its own events.
 * The links are read by batches of BATCH_SIZE, as in OutdatedShortcutCleanup, and the events of a batch are handed to
 *  Messenger before the next one is read.
 */
#[AsPeriodicTask('1 hour', schedule: 'raven')]
#[AsCommand('app:link-expiration-notice', 'Sends the expiration events of the links.')]
final class LinkExpirationNotice extends Command
{
    /**
     * Seconds the cache remembers a sent event: longer than an expired link lives before its cleanup.
     */
    private const int NOTICE_LIFETIME = 259200;

    /**
     * Links read at once.
     *
     * @author Claude
     */
    private const int BATCH_SIZE = 100;

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly LinkEventNotifier $notifier,
        private readonly EntityManagerInterface $entityManager,
        private readonly DoctrineLinkRepository $repository
    ) {
        parent::__construct();
    }

    /**
     * Finds the links expiring after `$from`, up to `$until` included. Reads a batch of BATCH_SIZE links at most, after
     *  the identifier of the last link read, or from the first link.
     *
     * @return Link[]
     */
    private function getLinksExpiringBetween(DateTimeImmutable $from, DateTimeImmutable $until, ?Uuid $afterId): array
    {
        $query = LinkKeysJoin::apply($this->repository->createQueryBuilder('link'), 'link');
        $query->where($query->expr()->gt('link.expiresAt', ':from'))
            ->andWhere($query->expr()->lte('link.expiresAt', ':until'))
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIMETZ_IMMUTABLE)
            ->orderBy('link.id', 'ASC')
            ->setMaxResults(self::BATCH_SIZE);

        if ($afterId !== null) {
            $query->andWhere('link.id > :afterId')->setParameter('afterId', $afterId, UuidType::NAME);
        }

        /** @var Link[] */
        return $query->getQuery()->getResult();
    }

    /**
     * Records the event of the link for its current expiration date.
     *
     * @return bool Whether the event had not been sent yet.
     * @throws InvalidArgumentException
     */
    private function markAsSent(Link $link, LinkEvent $event): bool
    {
        $isNew = false;
        $key = sprintf(
            'link_expiration_%s_%s_%d',
            $event->topicName(),
            $link->id->toRfc4122(),
            (int) $link->expiresAt?->getTimestamp()
        );

        $this->cache->get($key, static function (ItemInterface $item) use (&$isNew): bool {
            $item->expiresAfter(self::NOTICE_LIFETIME);
            $isNew = true;

            return true;
        });

        return $isNew;
    }

    /**
     * Queues the event of each link that has not received it yet.
     *
     * @param Link[] $links
     * @throws InvalidArgumentException
     */
    private function notifyLinks(array $links, LinkEvent $event): int
    {
        $count = 0;

        foreach ($links as $link) {
            if ($this->markAsSent($link, $event)) {
                $this->notifier->notify($event, $link);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Sends the event of each link expiring after `$from`, up to `$until` included, batch after batch, until a batch
     *  comes back short.
     *
     * @throws ExceptionInterface When the queue cannot be reached.
     * @throws InvalidArgumentException
     *
     * @author Claude
     */
    private function notifyExpiringBetween(DateTimeImmutable $from, DateTimeImmutable $until, LinkEvent $event): int
    {
        $count = 0;
        $lastId = null;

        do {
            $links = $this->getLinksExpiringBetween($from, $until, $lastId);
            $lastId = $links === [] ? $lastId : $links[array_key_last($links)]->id;
            $count += $this->notifyLinks($links, $event);

            $this->notifier->dispatchQueuedEvents();
            $this->entityManager->clear();

            $batchCount = count($links);
        } while ($batchCount === self::BATCH_SIZE);

        return $count;
    }

    /**
     * Sends the expiration events. An expired link stays in the database up to two days before the cleanup
     *  deletes it, the window searched for expired links.
     * @throws ExceptionInterface When the queue cannot be reached.
     * @throws InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = new DateTimeImmutable();

        $expiring = $this->notifyExpiringBetween($now, $now->modify('+1 day'), LinkEvent::Expiring);
        $expired = $this->notifyExpiringBetween($now->modify('-2 days'), $now, LinkEvent::Expired);

        $io->success(sprintf('Sent %d expiring and %d expired link event(s).', $expiring, $expired));

        return Command::SUCCESS;
    }
}
