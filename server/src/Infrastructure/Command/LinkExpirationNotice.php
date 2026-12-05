<?php

declare(strict_types=1);

namespace App\Infrastructure\Command;

use DateTimeImmutable;
use App\Domain\Entity\Link;
use App\Domain\Enum\LinkEvent;
use Doctrine\DBAL\Types\Types;
use Psr\Cache\InvalidArgumentException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Component\Console\Command\Command;
use App\Infrastructure\Repository\LinkRepository;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use App\Infrastructure\Notifier\LinkEventNotifier;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Hourly task sending `link.expiring` for the links expiring within a day, and `link.expired` for those
 *  whose expiration date has passed since the cleanup last ran (see OutdatedShortcutCleanup).
 * The cache remembers each event sent for a link and its expiration date, so none is sent twice while a new
 *  date gets its own events. The events go out once the command ends (see LinkEventNotifier).
 */
#[AsPeriodicTask('1 hour', schedule: 'raven')]
#[AsCommand('app:link-expiration-notice', 'Sends the expiration events of the links.')]
final class LinkExpirationNotice extends Command
{
    /**
     * Seconds the cache remembers a sent event: longer than an expired link lives before its cleanup.
     */
    private const int NOTICE_LIFETIME = 259200;

    private readonly LinkRepository $repository;

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly LinkEventNotifier $notifier,
        private readonly EntityManagerInterface $entityManager
    ) {
        $this->repository = $this->entityManager->getRepository(Link::class);

        parent::__construct();
    }

    /**
     * Finds the links expiring after `$from`, up to `$until` included.
     *
     * @return Link[]
     */
    private function getLinksExpiringBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $query = $this->repository->createQueryBuilder('link');
        $query->where($query->expr()->gt('link.expiresAt', ':from'))
            ->andWhere($query->expr()->lte('link.expiresAt', ':until'))
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIMETZ_IMMUTABLE);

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
     * Queues the expiration events. An expired link stays in the database up to two days before the cleanup
     *  deletes it, the window searched for expired links.
     * @throws InvalidArgumentException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $now = new DateTimeImmutable();

        $expiringLinks = $this->getLinksExpiringBetween($now, $now->modify('+1 day'));
        $expiredLinks = $this->getLinksExpiringBetween($now->modify('-2 days'), $now);

        $expiring = $this->notifyLinks($expiringLinks, LinkEvent::Expiring);
        $expired = $this->notifyLinks($expiredLinks, LinkEvent::Expired);

        $io->success(sprintf('Sent %d expiring and %d expired link event(s).', $expiring, $expired));

        return Command::SUCCESS;
    }
}
