<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use App\Domain\Link\Entity\Link;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use App\Domain\Link\Service\LinkModerationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use App\Infrastructure\Persistence\Repository\RetiredSlugRepository;
use App\Infrastructure\Persistence\Repository\DoctrineLinkRepository;

/**
 * Moderates a link outside the review of a report, such as an abuse reported by email:
 *  `app:link show|disable|enable|trust|untrust|delete <slug|uuid>`, and finds the links to a host,
 *  disabling them all with `--disable`: `app:link search <host>`.
 * `app:link release <slug>` lets the links take again a slug a link gave up (see RetiredSlug).
 * `show` prints the whole target URL, which the administrator needs to judge the link; every other output
 *  names its host only, since the path and the query can carry personal data or tokens.
 */
#[AsCommand('app:link', 'Shows, disables, enables, trusts, deletes or searches the links.')]
final class LinkCommand extends Command
{
    private const string SEARCH_ACTION = 'search';

    private const string RELEASE_ACTION = 'release';

    private const array LINK_ACTIONS = ['show', 'disable', 'enable', 'trust', 'untrust', 'delete'];

    private const string DATE_FORMAT = 'Y-m-d H:i:s T';

    /**
     * A lowercase host with at least one dot: neither `%` nor `_`, the `LIKE` wildcards, can reach the query.
     */
    private const string HOST_PATTERN = '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/D';

    public function __construct(
        private readonly LinkModerationService $service,
        private readonly DoctrineLinkRepository $repository,
        private readonly RetiredSlugRepository $retiredSlugs
    ) {
        parent::__construct();
    }

    /**
     * Declares the action, its target and the bulk option of a search.
     */
    protected function configure(): void
    {
        $actions = [...self::LINK_ACTIONS, self::SEARCH_ACTION, self::RELEASE_ACTION];

        $this
            ->addArgument('action', InputArgument::REQUIRED, implode(', ', $actions))
            ->addArgument('target', InputArgument::OPTIONAL, 'Slug or UUID of the link, host to search or slug to release')
            ->addOption('disable', null, InputOption::VALUE_NONE, 'Disables every link the search finds');
    }

    /**
     * Reads a string argument, empty when it is missing.
     */
    private function getString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * Names the host of the target URL of a link.
     */
    private static function getHost(Link $link): string
    {
        return parse_url($link->url, PHP_URL_HOST) ?: 'an unknown host';
    }

    /**
     * Prints the link, its options and the hosts of its destinations, without any secret.
     */
    private function show(SymfonyStyle $io, Link $link): int
    {
        $webhookUrl = $link->apiKey?->webhook?->url;
        $broker = $link->apiKey?->mqttBroker;
        $destinations = array_filter([
            $webhookUrl !== null ? sprintf('webhook to %s', parse_url($webhookUrl, PHP_URL_HOST)) : null,
            $broker !== null ? sprintf('MQTT broker %s', $broker->getHost()) : null
        ]);

        $io->definitionList(
            ['Id' => (string) $link->id],
            ['Slug' => $link->slug],
            ['URL' => $link->url],
            ['Enabled' => $link->enabled ? 'yes' : 'no'],
            ['Trusted' => $link->trust->granted ? 'yes' : 'no'],
            ['Reported' => $link->moderation->reported ? 'yes' : 'no'],
            ['Password' => $link->password !== null ? 'yes' : 'no'],
            ['Visits' => $link->maxVisits !== null ? sprintf('%d / %d', $link->visits, $link->maxVisits) : '-'],
            ['Created' => $link->createdAt->format(self::DATE_FORMAT)],
            ['Visited' => $link->visitedAt?->format(self::DATE_FORMAT) ?? 'never'],
            ['Expires' => $link->expiresAt?->format(self::DATE_FORMAT) ?? 'never'],
            ['API key' => $link->apiKey !== null ? 'yes' : 'no'],
            ['Destinations' => $destinations !== [] ? implode(', ', $destinations) : '-']
        );

        return Command::SUCCESS;
    }

    /**
     * Reports the outcome of a change of state, which leaves a link already in that state as it is.
     */
    private function printChange(SymfonyStyle $io, Link $link, bool $isChanged, string $state): int
    {
        if ($isChanged) {
            $io->success(sprintf('Link "%s" to %s is now %s.', $link->slug, self::getHost($link), $state));
        } else {
            $io->warning(sprintf('Link "%s" is already %s.', $link->slug, $state));
        }

        return Command::SUCCESS;
    }

    /**
     * Deletes the link once the administrator confirms it: the deletion cannot be undone.
     * @throws UniqueConstraintViolationException|ORMException
     */
    private function delete(SymfonyStyle $io, Link $link): int
    {
        $question = sprintf('Delete the link "%s" to %s? It cannot be undone.', $link->slug, self::getHost($link));

        if (!$io->confirm($question, false)) {
            $io->warning('Deletion cancelled.');

            return Command::FAILURE;
        }

        $this->service->deleteLink($link);
        $io->success(sprintf('Link "%s" deleted.', $link->slug));

        return Command::SUCCESS;
    }

    /**
     * Lists the links to the host and its subdomains, and disables them with `--disable`.
     * @throws UniqueConstraintViolationException|ORMException
     */
    private function search(InputInterface $input, SymfonyStyle $io): int
    {
        $host = strtolower($this->getString($input->getArgument('target')));

        if (preg_match(self::HOST_PATTERN, $host) !== 1) {
            $io->error(sprintf('"%s" is not a host, such as example.com.', $host));

            return Command::FAILURE;
        }

        $links = $this->repository->findByHost($host);
        $rows = array_map(static fn (Link $link) => [
            $link->id,
            $link->slug,
            self::getHost($link),
            $link->enabled ? 'yes' : 'no',
            $link->moderation->reported ? 'yes' : 'no',
            $link->createdAt->format(self::DATE_FORMAT)
        ], $links);

        $io->table(['Id', 'Slug', 'Host', 'Enabled', 'Reported', 'Created'], $rows);

        if (!$input->getOption('disable')) {
            $io->success(sprintf('Found %d link(s) to %s.', count($links), $host));

            return Command::SUCCESS;
        }

        $disabled = array_filter($links, fn (Link $link) => $this->service->setEnabled($link, false));
        $io->success(sprintf('Disabled %d of the %d link(s) to %s.', count($disabled), count($links), $host));

        return Command::SUCCESS;
    }

    /**
     * Lets the links take the slug again.
     *
     * @author Claude
     */
    private function release(InputInterface $input, SymfonyStyle $io): int
    {
        $slug = $this->getString($input->getArgument('target'));

        if (!$this->retiredSlugs->release($slug)) {
            $io->error(sprintf('No link gave up the slug "%s".', $slug));

            return Command::FAILURE;
        }

        $io->success(sprintf('A link can take the slug "%s" again.', $slug));

        return Command::SUCCESS;
    }

    /**
     * Runs the action given as first argument: a search, the release of a slug, or an action on the link reached by its slug or UUID.
     * @throws UniqueConstraintViolationException|ORMException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $action = $input->getArgument('action');

        if ($action === self::SEARCH_ACTION) {
            return $this->search($input, $io);
        }

        if ($action === self::RELEASE_ACTION) {
            return $this->release($input, $io);
        }

        if (!in_array($action, self::LINK_ACTIONS, true)) {
            $actions = implode(', ', [...self::LINK_ACTIONS, self::SEARCH_ACTION, self::RELEASE_ACTION]);
            $io->error(sprintf('Unknown action. Use one of: %s.', $actions));

            return Command::FAILURE;
        }

        $identifier = $this->getString($input->getArgument('target'));
        $link = $identifier !== '' ? $this->repository->findOneByIdentifier($identifier) : null;

        if ($link === null) {
            $io->error(sprintf('No link has the slug or identifier "%s".', $identifier));

            return Command::FAILURE;
        }

        return match ($action) {
            'show' => $this->show($io, $link),
            'disable' => $this->printChange($io, $link, $this->service->setEnabled($link, false), 'disabled'),
            'enable' => $this->printChange($io, $link, $this->service->setEnabled($link, true), 'enabled'),
            'trust' => $this->printChange($io, $link, $this->service->setTrusted($link, true), 'trusted'),
            'untrust' => $this->printChange($io, $link, $this->service->setTrusted($link, false), 'untrusted'),
            'delete' => $this->delete($io, $link)
        };
    }
}
