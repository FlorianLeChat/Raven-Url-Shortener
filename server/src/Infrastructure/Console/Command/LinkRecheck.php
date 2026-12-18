<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\UrlChecker;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Link\Exception\UnreachableUrl;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use App\Infrastructure\Persistence\Repository\LinkKeysJoin;
use App\Infrastructure\Persistence\Repository\DoctrineLinkRepository;

/**
 * Checks again the target URL of every enabled link, as its creation did (see UrlChecker), and lists the links
 *  whose target no longer answers, for the administrator to review: `app:link-recheck`. Nothing is changed,
 *  since a target may be down for a while only.
 * Each check can take up to 5 seconds, so the command is run by hand rather than scheduled. The links are read
 *  by batches of BATCH_SIZE, the entity manager cleared after each one. The output names the host of a target only.
 */
#[AsCommand('app:link-recheck', 'Lists the enabled links whose target URL no longer answers.')]
final class LinkRecheck extends Command
{
    /**
     * Links read at once.
     */
    private const int BATCH_SIZE = 100;

    public function __construct(
        private readonly UrlChecker $urlChecker,
        private readonly EntityManagerInterface $entityManager,
        private readonly DoctrineLinkRepository $repository
    ) {
        parent::__construct();
    }

    /**
     * Reads a batch of enabled links, in the order of their identifiers, with their API keys and destinations.
     *
     * @return Link[]
     */
    private function getEnabledLinks(int $offset): array
    {
        /** @var Link[] */
        return LinkKeysJoin::apply($this->repository->createQueryBuilder('link'), 'link')
            ->where('link.enabled = true')
            ->orderBy('link.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults(self::BATCH_SIZE)
            ->getQuery()
            ->getResult();
    }

    /**
     * Tells whether the target URL of the link still answers.
     */
    private function isReachable(Link $link): bool
    {
        try {
            $this->urlChecker->check($link->url);
        } catch (UnreachableUrl) {
            return false;
        }

        return true;
    }

    /**
     * Checks every enabled link, batch after batch, and prints those that no longer answer.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $checked = 0;
        $rows = [];

        do {
            $links = $this->getEnabledLinks($checked);

            foreach ($links as $link) {
                if (!$this->isReachable($link)) {
                    $rows[] = [$link->id, $link->slug, parse_url($link->url, PHP_URL_HOST) ?: 'an unknown host'];
                }
            }

            $this->entityManager->clear();

            $batchCount = count($links);
            $checked += $batchCount;
        } while ($batchCount === self::BATCH_SIZE);

        $io->table(['Id', 'Slug', 'Host'], $rows);
        $io->success(sprintf('Checked %d link(s): %d no longer answer.', $checked, count($rows)));

        return Command::SUCCESS;
    }
}
