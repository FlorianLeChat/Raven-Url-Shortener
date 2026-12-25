<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use Closure;
use Throwable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Cache\InvalidArgumentException;
use App\Infrastructure\Security\SecretBox;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use App\Infrastructure\Persistence\InstanceCounters;
use Symfony\Component\Console\Output\OutputInterface;
use App\Infrastructure\Persistence\Type\EncryptedStringType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Checks the services the API depends on and counts what it holds, for the administrator or a monitoring probe:
 *  `app:status [--format=json]`. The command fails when a check fails, so a probe reads its exit code.
 * - `database`: the connection answers;
 * - `cache`: Valkey and the database store an item, through the pool of the rate limiters, whose saves fail as soon as one
 *    of them does;
 * - `encryption`: `ENCRYPTION_KEY` is set, and no link secret is left in clear (see LinkSecretsEncryption);
 * - `failed messages`: the messages waiting in the `failed` queue, a warning only, since one failed email
 *    does not stop the API.
 * The worker is left out: its heartbeat file lives in its own container (see WorkerHeartbeatListener),
 *  whose health check reads it. The counters need the database, and are skipped when it does not answer.
 */
#[AsCommand('app:status', 'Checks the services of the API and counts the links, reports and keys.')]
final class StatusCommand extends Command
{
    private const string OK = 'OK';

    private const string WARNING = 'WARNING';

    private const string FAILED = 'FAILED';

    private const string FORMAT_JSON = 'json';

    private const string CACHE_PROBE_KEY = 'app_status_probe';

    /**
     * @param CacheItemPoolInterface $cache The pool of the rate limiters, stored in Valkey and in the database in production.
     * @param MessageCountAwareInterface $failedTransport The `failed` queue.
     */
    public function __construct(
        private readonly Connection $connection,
        #[Autowire(service: 'cache.rate_limiter')]
        private readonly CacheItemPoolInterface $cache,
        private readonly MessageCountAwareInterface $failedTransport,
        private readonly InstanceCounters $counters
    ) {
        parent::__construct();
    }

    /**
     * Declares the output format.
     */
    protected function configure(): void
    {
        $this->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format: text or json', 'text');
    }

    /**
     * Runs a check, turning any exception into a failure named after its class: its message could hold
     *  the address of a server.
     *
     * @param Closure(): array{string, string} $check
     * @return array{status: string, detail: string}
     */
    private static function runCheck(Closure $check): array
    {
        try {
            [$status, $detail] = $check();
        } catch (Throwable $exception) {
            [$status, $detail] = [self::FAILED, basename(str_replace('\\', '/', $exception::class))];
        }

        return ['status' => $status, 'detail' => $detail];
    }

    /**
     * Stores and deletes an item in the cache: an unreachable Valkey makes the pool answer false, not throw.
     *
     * @return array{string, string}
     * @throws InvalidArgumentException
     */
    private function checkCache(): array
    {
        $item = $this->cache->getItem(self::CACHE_PROBE_KEY)->set(true);
        $isSaved = $this->cache->save($item);
        $this->cache->deleteItem(self::CACHE_PROBE_KEY);

        return $isSaved ? [self::OK, 'reachable'] : [self::FAILED, 'unreachable'];
    }

    /**
     * Counts the link secrets left in clear, once the encryption key is known to be set.
     *
     * @return array{string, string}
     * @throws Exception
     */
    private function checkEncryption(): array
    {
        if (!EncryptedStringType::hasSecretBox()) {
            return [self::FAILED, 'ENCRYPTION_KEY is empty'];
        }

        $clearValues = 0;

        foreach (LinkSecretsEncryption::COLUMNS as $table => $column) {
            $sql = sprintf('SELECT COUNT(*) ' . LinkSecretsEncryption::CLEAR_VALUES, $table, $column);
            $count = $this->connection->fetchOne($sql, ['prefix' => SecretBox::PREFIX . '%']);
            $clearValues += is_numeric($count) ? (int) $count : 0;
        }

        return $clearValues === 0
            ? [self::OK, 'every link secret is encrypted']
            : [self::FAILED, sprintf('%d link secret(s) in clear: run app:link-secrets-encrypt', $clearValues)];
    }

    /**
     * Runs every check.
     *
     * @return array<string, array{status: string, detail: string}>
     */
    private function runChecks(): array
    {
        return [
            'database' => self::runCheck(function (): array {
                $this->connection->executeQuery('SELECT 1');

                return [self::OK, 'reachable'];
            }),
            'cache' => self::runCheck($this->checkCache(...)),
            'encryption' => self::runCheck($this->checkEncryption(...)),
            'failed messages' => self::runCheck(function (): array {
                $count = $this->failedTransport->getMessageCount();

                return [$count === 0 ? self::OK : self::WARNING, sprintf('%d message(s)', $count)];
            })
        ];
    }

    /**
     * Prints the checks and the counters, as tables or as JSON, and fails when a check failed.
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $checks = $this->runChecks();
        $counters = $checks['database']['status'] === self::OK ? $this->counters->getCounters() : [];
        $isHealthy = !in_array(self::FAILED, array_column($checks, 'status'), true);

        if ($input->getOption('format') === self::FORMAT_JSON) {
            $output->writeln((string) json_encode(
                ['healthy' => $isHealthy, 'checks' => $checks, 'counters' => $counters],
                JSON_PRETTY_PRINT
            ));
        } else {
            $io = new SymfonyStyle($input, $output);
            $checkRows = array_map(
                static fn (string $name, array $check) => [$name, $check['status'], $check['detail']],
                array_keys($checks),
                $checks
            );
            $counterRows = array_map(null, array_keys($counters), $counters);

            $io->table(['Check', 'Status', 'Detail'], $checkRows);
            $io->table(['Counter', 'Value'], $counterRows);
        }

        return $isHealthy ? Command::SUCCESS : Command::FAILURE;
    }
}
