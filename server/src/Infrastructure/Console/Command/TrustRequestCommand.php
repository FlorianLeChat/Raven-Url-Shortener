<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use App\Domain\Shared\Page;
use Symfony\Component\Uid\Uuid;
use App\Responder\MessageTranslator;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Trust\Entity\TrustRequest;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use App\Domain\Trust\Exception\TrustedUrlChanged;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Domain\Trust\Service\ReviewTrustRequestService;
use App\Domain\Trust\Exception\TrustRequestAlreadyReviewed;
use App\Infrastructure\Persistence\Repository\DoctrineTrustRequestRepository;

/**
 * Lists and reviews the trust requests of the link owners from the server, as the administrator routes do,
 *  without handing out the administrator API key: `app:trust-request list|review`.
 *
 * @author Claude
 */
#[AsCommand('app:trust-request', 'Lists or reviews the trust requests of the links.')]
final class TrustRequestCommand extends Command
{
    private const array ACTIONS = ['list', 'review'];

    private const string ALL_STATUSES = 'all';

    private const string DATE_FORMAT = 'Y-m-d H:i:s T';

    /**
     * Characters of the reason shown in the table: a reason holds up to 500.
     */
    private const int REASON_WIDTH = 60;

    public function __construct(
        private readonly ReviewTrustRequestService $service,
        private readonly DoctrineTrustRequestRepository $repository,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct();
    }

    /**
     * Declares the action, the request and decision of a review, and the filter of the list.
     *
     * @author Claude
     */
    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::REQUIRED, implode(', ', self::ACTIONS))
            ->addArgument('id', InputArgument::OPTIONAL, 'UUID of the trust request to review')
            ->addArgument('decision', InputArgument::OPTIONAL, 'Decision of the review: accepted or rejected')
            ->addOption(
                'status',
                's',
                InputOption::VALUE_REQUIRED,
                sprintf('Status of the listed requests: pending, accepted, rejected or %s', self::ALL_STATUSES),
                'pending'
            )
            ->addOption('page', 'p', InputOption::VALUE_REQUIRED, 'Page of the listed requests, from 1', '1');
    }

    /**
     * Reads a string argument or option, empty when it is missing.
     *
     * @author Claude
     */
    private static function getString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * Prints a page of the requests of the status, the oldest first, with the host of each link, then the number of
     *  requests on every page.
     *
     * @author Claude
     */
    private function list(InputInterface $input, SymfonyStyle $io): int
    {
        $filter = self::getString($input->getOption('status'));

        try {
            $status = ReviewTrustRequestService::parseStatus($filter === self::ALL_STATUSES ? '' : $filter);
        } catch (ValidationFailed) {
            $io->error(sprintf('Unknown status "%s".', $filter));

            return Command::FAILURE;
        }

        try {
            $page = $this->service->listRequests($status, (int) self::getString($input->getOption('page')));
        } catch (ValidationFailed) {
            $io->error(sprintf('The page must be a number from 1 to %d.', Page::MAX_NUMBER));

            return Command::FAILURE;
        }

        $rows = array_map(static fn (TrustRequest $request): array => [
            $request->id,
            $request->link->slug,
            (string) parse_url($request->link->url, PHP_URL_HOST),
            mb_strimwidth($request->reason, 0, self::REASON_WIDTH, '...'),
            $request->status->value,
            $request->createdAt->format(self::DATE_FORMAT)
        ], $page->items);

        $io->table(['Id', 'Link', 'Host', 'Reason', 'Status', 'Created'], $rows);
        $io->text(sprintf('Page %d, total: %d.', $page->number, $page->total));

        return Command::SUCCESS;
    }

    /**
     * Records the decision on the request reached by its UUID.
     *
     * @author Claude
     */
    private function review(InputInterface $input, SymfonyStyle $io): int
    {
        $id = self::getString($input->getArgument('id'));
        $request = Uuid::isValid($id) ? $this->repository->find($id) : null;

        if ($request === null) {
            $io->error(sprintf('No trust request has the identifier "%s".', $id));

            return Command::FAILURE;
        }

        try {
            $this->service->reviewRequest($request, self::getString($input->getArgument('decision')));
        } catch (ValidationFailed) {
            $io->error('The decision must be accepted or rejected.');

            return Command::FAILURE;
        } catch (TrustRequestAlreadyReviewed | TrustedUrlChanged $exception) {
            $io->error(MessageTranslator::translate($this->translator, $exception->toMessage()));

            return Command::FAILURE;
        }

        $io->success(sprintf('Trust request %s %s.', $request->id, $request->status->value));

        return Command::SUCCESS;
    }

    /**
     * Runs the action given as first argument.
     *
     * @author Claude
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        return match ($input->getArgument('action')) {
            'list' => $this->list($input, $io),
            'review' => $this->review($input, $io),
            default => $this->failOnUnknownAction($io)
        };
    }

    /**
     * Lists the known actions.
     *
     * @author Claude
     */
    private function failOnUnknownAction(SymfonyStyle $io): int
    {
        $io->error(sprintf('Unknown action. Use one of: %s.', implode(', ', self::ACTIONS)));

        return Command::FAILURE;
    }
}
