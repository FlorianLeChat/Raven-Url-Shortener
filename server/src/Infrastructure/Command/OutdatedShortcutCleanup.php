<?php

declare(strict_types=1);

namespace App\Infrastructure\Command;

use DateTime;
use App\Domain\Entity\Link;
use App\Domain\Enum\LinkEvent;
use Doctrine\DBAL\Types\Types;
use App\Domain\Enum\MaxVisitsAction;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\Console\Command\Command;
use App\Infrastructure\Repository\LinkRepository;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use App\Infrastructure\Notifier\LinkEventNotifier;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Daily task deleting the links expired for more than a day, left unvisited for more than a year
 *  (a link never visited counts from its creation), or out of visits when their creator chose to delete them then. Each deletion sends `link.deleted`
 *  once the command ends (see LinkEventNotifier).
 * The links are read and deleted by batches of BATCH_SIZE, the entity manager cleared after each one,
 *  so the memory used does not grow with their number: a deleted link no longer matches the query,
 *  which reads the next batch from the start.
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:shortcut-cleanup', 'Deletes expired shortcut links from the database.')]
final class OutdatedShortcutCleanup extends Command
{
    /**
     * Links read, deleted and flushed at once.
     */
    private const int BATCH_SIZE = 100;

    private readonly LinkRepository $repository;

    public function __construct(
        private readonly LinkEventNotifier $notifier,
        private readonly EntityManagerInterface $entityManager
    ) {
        $this->repository = $this->entityManager->getRepository(Link::class);

        parent::__construct();
    }

    /**
     * Finds the links expired for more than a day or last visited, or never visited and created, more than a year
     *  ago, and those out of visits
     *  whose creator chose `delete`: a visit deletes them as it takes the last one, but an update lowering the limit
     *  below the visits already counted does not. Reads a batch of BATCH_SIZE links at most.
     *
     * @return Link[]
     */
    private function getExpiredLinks(): array
    {
        $query = $this->repository->createQueryBuilder('link');
        $isOutOfVisits = $query->expr()->andX(
            $query->expr()->gte('link.visits', 'link.maxVisits'),
            $query->expr()->eq('link.maxVisitsAction', ':deleteAction')
        );

        $query->where($query->expr()->lte('link.expiresAt', ':oneDayAgo'))
            ->orWhere($query->expr()->lte('COALESCE(link.visitedAt, link.createdAt)', ':oneYearAgo'))
            ->orWhere($isOutOfVisits)
            ->setParameter('oneDayAgo', new DateTime('-1 day'), Types::DATETIME_MUTABLE)
            ->setParameter('oneYearAgo', new DateTime('-1 year'), Types::DATETIME_MUTABLE)
            ->setParameter('deleteAction', MaxVisitsAction::Delete->value)
            ->setMaxResults(self::BATCH_SIZE);

        /** @var Link[] */
        return $query->getQuery()->getResult();
    }

    /**
     * Queues the deletion event and schedules the deletion of the link, without flushing it yet. The output names
     *  the host of the target URL only: its path and query can carry personal data or tokens.
     */
    private function deleteExpiredLink(SymfonyStyle $io, Link $link): void
    {
        $io->text(sprintf(
            'Deleting shortcut \'%s\' to %s (%s)...',
            $link->slug,
            parse_url($link->url, PHP_URL_HOST) ?: 'an unknown host',
            $link->id
        ));

        $this->notifier->notify(LinkEvent::Deleted, $link, ['reason' => 'cleanup']);
        $this->entityManager->remove($link);
    }

    /**
     * Deletes every outdated link, batch after batch, until a batch comes back short.
     * @throws UniqueConstraintViolationException|ORMException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $count = 0;

        do {
            $links = $this->getExpiredLinks();

            foreach ($links as $link) {
                $this->deleteExpiredLink($io, $link);
            }

            $this->entityManager->flush();
            $this->entityManager->clear();

            $batchCount = count($links);
            $count += $batchCount;
        } while ($batchCount === self::BATCH_SIZE);

        $io->success(sprintf('Deleted %d expired shortcut link(s).', $count));

        return Command::SUCCESS;
    }
}
