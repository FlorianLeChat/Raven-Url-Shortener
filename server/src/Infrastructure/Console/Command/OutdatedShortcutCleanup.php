<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTime;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\Link\Enum\MaxVisitsAction;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use App\Infrastructure\Messaging\LinkEventNotifier;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use App\Infrastructure\Persistence\Repository\LinkKeysJoin;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use App\Infrastructure\Persistence\Repository\DoctrineLinkRepository;

/**
 * Daily task deleting the links expired for more than a day, left unvisited for more than a year
 *  (a link never visited counts from its creation), or out of visits when their creator chose to delete them then.
 * Each deletion sends `link.deleted` once the command ends (see LinkEventNotifier), and a management key left
 *  without any link is deleted with them.
 * The links are read and deleted by batches of BATCH_SIZE, the entity manager cleared after each one,
 *  so the memory used does not grow with their number. Each batch starts after the identifier of the last link
 *  of the one before, on the primary key: the conditions of the query use no index together, so starting again
 *  from the first link, or skipping an offset, would scan the whole table at every batch. `--dry-run` lists the
 *  links without deleting them.
 *
 * @author Florian Trayon
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:shortcut-cleanup', 'Deletes expired shortcut links from the database.')]
final class OutdatedShortcutCleanup extends Command
{
    /**
     * Links read, deleted and flushed at once.
     */
    private const int BATCH_SIZE = 100;

    public function __construct(
        private readonly LinkEventNotifier $notifier,
        private readonly EntityManagerInterface $entityManager,
        private readonly DoctrineLinkRepository $repository
    ) {
        parent::__construct();
    }

    /**
     * Declares the option listing the links without deleting them.
     */
    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Lists the links to delete without deleting them');
    }

    /**
     * Finds the links expired for more than a day or last visited, or never visited and created, more than a year
     *  ago, and those out of visits
     *  whose creator chose `delete`: a visit deletes them as it takes the last one, but an update lowering the limit
     *  below the visits already counted does not. Reads a batch of BATCH_SIZE links at most, after the identifier
     *  of the last link read, or from the first link.
     *
     * @return Link[]
     *
     * @author Florian Trayon
     */
    private function getExpiredLinks(?Uuid $afterId): array
    {
        $query = LinkKeysJoin::apply($this->repository->createQueryBuilder('link'), 'link');
        $isOutOfVisits = $query->expr()->andX(
            $query->expr()->gte('link.visits', 'link.maxVisits'),
            $query->expr()->eq('link.maxVisitsAction', ':deleteAction')
        );
        $isOutdated = $query->expr()->orX(
            $query->expr()->lte('link.expiresAt', ':oneDayAgo'),
            $query->expr()->lte('COALESCE(link.visitedAt, link.createdAt)', ':oneYearAgo'),
            $isOutOfVisits
        );

        $query->where($isOutdated)
            ->setParameter('oneDayAgo', new DateTime('-1 day'), Types::DATETIME_MUTABLE)
            ->setParameter('oneYearAgo', new DateTime('-1 year'), Types::DATETIME_MUTABLE)
            ->setParameter('deleteAction', MaxVisitsAction::Delete->value)
            ->orderBy('link.id', 'ASC')
            ->setMaxResults(self::BATCH_SIZE);

        if ($afterId !== null) {
            $query->andWhere('link.id > :afterId')->setParameter('afterId', $afterId, UuidType::NAME);
        }

        /** @var Link[] */
        return $query->getQuery()->getResult();
    }

    /**
     * Queues the deletion event of the link, unless it is a dry run. The output names the host of the target URL
     *  only: its path and query can carry personal data or tokens.
     *
     * @author Florian Trayon
     */
    private function announceDeletion(SymfonyStyle $io, Link $link, bool $isDryRun): void
    {
        $io->text(sprintf(
            '%s shortcut \'%s\' to %s (%s)...',
            $isDryRun ? 'Would delete' : 'Deleting',
            $link->slug,
            parse_url($link->url, PHP_URL_HOST) ?: 'an unknown host',
            $link->id
        ));

        if ($isDryRun) {
            return;
        }

        $this->notifier->notify(LinkEvent::Deleted, $link, ['reason' => 'cleanup']);
    }

    /**
     * Deletes every outdated link, batch after batch, until a batch comes back short.
     * @throws UniqueConstraintViolationException|ORMException
     *
     * @author Florian Trayon
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $isDryRun = (bool) $input->getOption('dry-run');
        $count = 0;
        $lastId = null;

        do {
            $links = $this->getExpiredLinks($lastId);
            $lastId = $links === [] ? $lastId : $links[array_key_last($links)]->id;

            foreach ($links as $link) {
                $this->announceDeletion($io, $link, $isDryRun);
            }

            if (!$isDryRun) {
                $this->repository->remove(...$links);
            }

            $this->entityManager->clear();

            $batchCount = count($links);
            $count += $batchCount;
        } while ($batchCount === self::BATCH_SIZE);

        $summary = $isDryRun ? 'Would delete %d expired shortcut link(s).' : 'Deleted %d expired shortcut link(s).';
        $io->success(sprintf($summary, $count));

        return Command::SUCCESS;
    }
}
