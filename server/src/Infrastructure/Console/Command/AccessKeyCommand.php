<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use Closure;
use DateTimeImmutable;
use Random\RandomException;
use Symfony\Component\Uid\Uuid;
use DateMalformedStringException;
use App\Responder\MessageTranslator;
use App\Domain\Shared\ValidationFailed;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\AccessKey\Entity\AccessKey;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Domain\AccessKey\Service\AccessKeyService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Domain\AccessKey\Exception\AccessKeyAlreadyRevoked;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use App\Infrastructure\Persistence\Repository\DoctrineAccessKeyRepository;

/**
 * Creates, lists and revokes the access keys from the server, as the administrator routes do,
 *  without handing out the administrator API key, and rotates or updates them, which only the console does:
 *  `app:access-key create|list|rotate|update|revoke`.
 */
#[AsCommand('app:access-key', 'Creates, lists, rotates, updates or revokes the access keys.')]
final class AccessKeyCommand extends Command
{
    private const array ACTIONS = ['create', 'list', 'rotate', 'update', 'revoke'];

    private const string DATE_FORMAT = 'Y-m-d H:i:s T';

    public function __construct(
        private readonly AccessKeyService $service,
        private readonly DoctrineAccessKeyRepository $repository,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct();
    }

    /**
     * Declares the action, its target, the options of a creation or an update, and the filter of the list.
     */
    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::REQUIRED, implode(', ', self::ACTIONS))
            ->addArgument('target', InputArgument::OPTIONAL, 'Name of the key to create, or UUID of the key to change')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'New name of the key to update')
            ->addOption(
                'capability',
                'c',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Capability granted by the key: ' . implode(', ', AccessKeyCapability::values())
            )
            ->addOption(
                'origin',
                'o',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Browser origin allowed with the private_api capability'
            )
            ->addOption(
                'tool',
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Tool of the MCP server the key is limited to, such as get_link; empty, the limit is lifted'
            )
            ->addOption(
                'expiration',
                null,
                InputOption::VALUE_REQUIRED,
                'Expiration date, between tomorrow and one year from now; empty, the key never expires;'
                    . ' left out, a created key never expires and a changed key keeps its date'
            )
            ->addOption(
                'expiring',
                null,
                InputOption::VALUE_REQUIRED,
                'Lists only the active keys expiring within this number of days'
            );
    }

    /**
     * Reads an array option as a list of strings, null when the option is not given.
     *
     * @return list<string>|null
     */
    private function getListOption(InputInterface $input, string $name): ?array
    {
        $values = $input->getOption($name);
        $values = is_array($values) ? array_values(array_filter($values, 'is_string')) : [];

        return $values !== [] ? $values : null;
    }

    /**
     * Reads the tools the key is limited to, null when the option is not given. An empty value lifts the limit.
     *
     * @return list<string>|null
     *
     * @author Claude
     */
    private function getTools(InputInterface $input): ?array
    {
        $tools = $this->getListOption($input, 'tool');

        return $tools === [''] ? [] : $tools;
    }

    /**
     * Reads a string argument or option, null when it is missing.
     */
    private function getString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * Prints every violation of a refused change, one line per field.
     */
    private function printViolations(SymfonyStyle $io, ValidationFailed $exception): void
    {
        $lines = [];

        foreach ($exception->violations as $field => $violations) {
            foreach ($violations as $violation) {
                $message = MessageTranslator::translate($this->translator, $violation->message);
                $lines[] = sprintf('%s: %s', $field, $message);
            }
        }

        $io->error($lines);
    }

    /**
     * Prints the clear value of a new key, shown this once.
     */
    private function printNewKey(SymfonyStyle $io, AccessKey $accessKey, string $verb): void
    {
        $io->success(sprintf('Access key "%s" %s (%s).', $accessKey->name, $verb, $accessKey->id));
        $io->writeln((string) $accessKey->plainKey);
        $io->warning('Store this key now: it will never be shown again.');
    }

    /**
     * Runs a change of the key and prints the refusal of the service, if any.
     *
     * @param Closure(): void $change
     */
    private function runChange(SymfonyStyle $io, Closure $change): int
    {
        try {
            $change();
        } catch (ValidationFailed $exception) {
            $this->printViolations($io, $exception);

            return Command::FAILURE;
        } catch (AccessKeyAlreadyRevoked $exception) {
            $io->error(MessageTranslator::translate($this->translator, $exception->toMessage()));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * Creates the key and prints its clear value.
     * @throws RandomException|UniqueConstraintViolationException|ORMException
     */
    private function create(InputInterface $input, SymfonyStyle $io): int
    {
        return $this->runChange($io, function () use ($input, $io): void {
            $accessKey = $this->service->createAccessKey(
                $this->getString($input->getArgument('target')) ?? '',
                $this->getListOption($input, 'capability') ?? [],
                $this->getListOption($input, 'origin') ?? [],
                $this->getString($input->getOption('expiration')) ?? '',
                $this->getTools($input) ?? []
            );

            $this->printNewKey($io, $accessKey, 'created');
        });
    }

    /**
     * Prints the keys, the most recent first, without their values: with `--expiring`, only the active keys
     *  expiring within that number of days, so they can be renewed before their holder is refused.
     * @throws DateMalformedStringException
     */
    private function list(InputInterface $input, SymfonyStyle $io): int
    {
        $accessKeys = $this->service->listAccessKeys();
        $expiringDays = $this->getString($input->getOption('expiring'));

        if ($expiringDays !== null) {
            $limit = new DateTimeImmutable(sprintf('+%d days', (int) $expiringDays));
            $isExpiring = static fn (AccessKey $accessKey) => $accessKey->expiresAt !== null
                && $accessKey->expiresAt <= $limit
                && $accessKey->isActive();
            $accessKeys = array_filter($accessKeys, $isExpiring);
        }

        $rows = array_map(static fn (AccessKey $accessKey) => [
            $accessKey->id,
            $accessKey->name,
            implode(', ', $accessKey->capabilities),
            implode(', ', $accessKey->allowedOrigins),
            $accessKey->assistantTools !== [] ? implode(', ', $accessKey->assistantTools) : 'all',
            $accessKey->isActive() ? 'yes' : 'no',
            $accessKey->expiresAt?->format(self::DATE_FORMAT) ?? 'never',
            $accessKey->revokedAt?->format(self::DATE_FORMAT) ?? '-'
        ], $accessKeys);

        $io->table(['Id', 'Name', 'Capabilities', 'Origins', 'Tools', 'Active', 'Expires', 'Revoked'], $rows);

        return Command::SUCCESS;
    }

    /**
     * Applies the action to the key reached by its UUID.
     * @throws RandomException|UniqueConstraintViolationException|ORMException
     */
    private function change(InputInterface $input, SymfonyStyle $io, string $action): int
    {
        $id = $this->getString($input->getArgument('target')) ?? '';
        $accessKey = Uuid::isValid($id) ? $this->repository->find($id) : null;

        if ($accessKey === null) {
            $io->error(sprintf('No access key has the identifier "%s".', $id));

            return Command::FAILURE;
        }

        $expiration = $this->getString($input->getOption('expiration'));

        return $this->runChange($io, match ($action) {
            'rotate' => function () use ($io, $accessKey, $expiration): void {
                $newKey = $this->service->rotateAccessKey($accessKey, $expiration);

                $this->printNewKey($io, $newKey, 'replaced');
            },
            'update' => function () use ($input, $io, $accessKey, $expiration): void {
                $capabilities = $this->getListOption($input, 'capability');
                $origins = $this->getListOption($input, 'origin');

                $tools = $this->getTools($input);

                $this->service->updateAccessKey(
                    $accessKey,
                    $capabilities,
                    $origins,
                    $expiration,
                    assistantTools: $tools,
                    name: $this->getString($input->getOption('name'))
                );
                $io->success(sprintf('Access key "%s" updated.', $accessKey->name));
            },
            default => function () use ($io, $accessKey): void {
                $this->service->revokeAccessKey($accessKey);
                $io->success(sprintf('Access key "%s" revoked.', $accessKey->name));
            }
        });
    }

    /**
     * Runs the action given as first argument.
     * @throws RandomException|UniqueConstraintViolationException|ORMException|DateMalformedStringException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $action = $input->getArgument('action');

        return match ($action) {
            'create' => $this->create($input, $io),
            'list' => $this->list($input, $io),
            'rotate', 'update', 'revoke' => $this->change($input, $io, $action),
            default => $this->failOnUnknownAction($io)
        };
    }

    /**
     * Lists the known actions.
     */
    private function failOnUnknownAction(SymfonyStyle $io): int
    {
        $io->error(sprintf('Unknown action. Use one of: %s.', implode(', ', self::ACTIONS)));

        return Command::FAILURE;
    }
}
