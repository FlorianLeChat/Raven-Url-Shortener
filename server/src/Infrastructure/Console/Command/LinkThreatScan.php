<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\ThreatType;
use App\Domain\Report\Entity\Report;
use App\Domain\Link\Port\ThreatChecker;
use App\Domain\Link\Service\ThreatCheck;
use App\Domain\Report\Enum\ReportSource;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Console\Command\Command;
use App\Domain\Report\Service\ReportLinkService;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use App\Domain\Link\Exception\ThreatCheckUnavailable;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use App\Infrastructure\Persistence\Repository\DoctrineLinkRepository;

/**
 * Daily task checking again the target URLs of the links with Google Safe Browsing, since a safe site may be hacked or
 *  bought back later. It files a report against each suspected link: the link is locked at once, and waits for the
 *  administrator in the list of reports and in the daily summary, sent an hour later (see UserReportSummary).
 * A trusted link is checked too, and loses its trust when it is suspected (see ReportLinkService::reportThreat()):
 *  nobody watches the page behind it once it is trusted.
 * Links disabled or locked by their reports are left out, and so are, for REVIEW_GRACE_DAYS, those whose report the
 *  administrator rejected, as long as their URL stays the same: Google may keep a wrong suspicion for days.
 * Each batch costs a single request of the quota. Only the identifier and the URL of its links are read, after the
 *  identifier of the last link of the one before, as OutdatedShortcutCleanup does. A batch Google gives no
 *  answer for is skipped, so an address Google refuses never hides the links after it, and the command fails at the
 *  end; MAX_FAILURES batches in a row end it at once.
 *
 * @author Claude
 */
#[AsPeriodicTask('1 day', from: '23:00', schedule: 'raven')]
#[AsCommand('app:link-threat-scan', 'Reports the links whose target URL is suspected by Google Safe Browsing.')]
final class LinkThreatScan extends Command
{
    /**
     * Days a link is left alone after the administrator rejected its Safe Browsing report.
     *
     * @author Claude
     */
    private const int REVIEW_GRACE_DAYS = 30;

    /**
     * Batches without an answer in a row that end the command, since Google is then most likely down.
     *
     * @author Claude
     */
    private const int MAX_FAILURES = 3;

    /**
     * @param string $locale Language of the reports (`kernel.default_locale`).
     *
     * @author Claude
     */
    public function __construct(
        private readonly string $locale,
        private readonly ThreatCheck $threatCheck,
        private readonly ReportLinkService $reportService,
        private readonly TranslatorInterface $translator,
        private readonly DoctrineLinkRepository $repository,
        private readonly EntityManagerInterface $entityManager
    ) {
        parent::__construct();
    }

    /**
     * Reads the identifier and the URL of a batch of links to check, after the identifier given, or from the first.
     *
     * @return list<array{id: Uuid, url: string}>
     *
     * @author Claude
     */
    private function getLinks(?Uuid $afterId): array
    {
        $settled = $this->entityManager->createQueryBuilder()
            ->select('1')
            ->from(Report::class, 'report')
            ->where('report.link = link')
            ->andWhere('report.source = :source')
            ->andWhere('report.suspectedUrl = link.url')
            ->andWhere('report.status = :pending OR (report.status = :rejected AND report.reviewedAt > :reviewedAfter)');

        $query = $this->repository->createQueryBuilder('link');
        $query->select('link.id', 'link.url')
            ->where('link.enabled = true')
            ->andWhere('link.trust.granted = true OR link.moderation.reported = false')
            ->andWhere($query->expr()->not($query->expr()->exists($settled->getDQL())))
            ->setParameter('source', ReportSource::SafeBrowsing->value)
            ->setParameter('pending', ReportStatus::Pending->value)
            ->setParameter('rejected', ReportStatus::Rejected->value)
            ->setParameter(
                'reviewedAfter',
                new DateTimeImmutable(sprintf('-%d days', self::REVIEW_GRACE_DAYS)),
                Types::DATETIMETZ_IMMUTABLE
            )
            ->orderBy('link.id', 'ASC')
            ->setMaxResults(ThreatChecker::MAX_URLS);

        if ($afterId !== null) {
            $query->andWhere('link.id > :afterId')->setParameter('afterId', $afterId, UuidType::NAME);
        }

        /** @var list<array{id: Uuid, url: string}> */
        return $query->getQuery()->getArrayResult();
    }

    /**
     * Writes the reason of the report, naming the threats in the language of the instance.
     *
     * @param list<ThreatType> $threats
     *
     * @author Claude
     */
    private function describe(array $threats): string
    {
        $translate = fn (string $key, array $parameters = []): string
            => $this->translator->trans($key, $parameters, 'report', $this->locale);
        $names = array_map(static fn (ThreatType $threat): string => $translate('threat.' . $threat->value), $threats);

        return $translate('threat.reason', ['%threats%' => implode(', ', $names)]);
    }

    /**
     * Files a report against each suspected link of the batch, unless its URL changed meanwhile. The output
     *  names the slug and the host only: the path and the query of a target URL can carry personal data or tokens.
     *
     * @param list<array{id: Uuid, url: string}> $links
     * @return int Number of links reported.
     * @throws ThreatCheckUnavailable
     *
     * @author Claude
     */
    private function scan(array $links, SymfonyStyle $io): int
    {
        $threats = $this->threatCheck->findThreats(array_column($links, 'url'));
        $suspects = array_filter($links, static fn (array $link): bool => isset($threats[$link['url']]));
        $find = fn (array $link): ?Link => $this->repository->findOneByIdentifier($link['id']->toRfc4122());
        $isSuspected = static fn (Link $link): bool => isset($threats[$link->url]);
        $entities = array_filter(array_filter(array_map($find, $suspects)), $isSuspected);

        foreach ($entities as $link) {
            $this->reportService->reportThreat($link, $this->describe($threats[$link->url]));

            $host = parse_url($link->url, PHP_URL_HOST) ?: 'an unknown host';
            $io->text(sprintf('Reported shortcut \'%s\' to %s (%s).', $link->slug, $host, $link->id));
        }

        return count($entities);
    }

    /**
     * Checks every link, batch after batch, until a batch comes back short or Google stops answering. Does nothing
     *  while the check is off.
     *
     * @author Claude
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->threatCheck->isEnabled()) {
            $io->text('The Google Safe Browsing check is off.');

            return Command::SUCCESS;
        }

        $checked = 0;
        $reported = 0;
        $skipped = 0;
        $failures = 0;
        $lastId = null;

        do {
            $links = $this->getLinks($lastId);
            $lastId = $links === [] ? $lastId : $links[array_key_last($links)]['id'];

            $batchCount = count($links);

            try {
                $reported += $this->scan($links, $io);
                $checked += $batchCount;
                $failures = 0;
            } catch (ThreatCheckUnavailable) {
                $skipped += $batchCount;
                $failures++;
            }

            $this->entityManager->clear();
        } while ($batchCount === ThreatChecker::MAX_URLS && $failures < self::MAX_FAILURES);

        if ($skipped > 0) {
            $io->error(sprintf(
                'Google Safe Browsing gave no answer for %d link(s). Checked %d link(s): %d reported.',
                $skipped,
                $checked,
                $reported
            ));

            return Command::FAILURE;
        }

        $io->success(sprintf('Checked %d link(s): %d reported.', $checked, $reported));

        return Command::SUCCESS;
    }
}
