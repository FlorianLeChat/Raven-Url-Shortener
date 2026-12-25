<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use DateTimeImmutable;
use Random\RandomException;
use Doctrine\DBAL\Types\Types;
use App\Domain\Link\Entity\LinkApiKey;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\Link\Service\ManagementKeys;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use App\Infrastructure\Persistence\Repository\LinkApiKeyRepository;

/**
 * Daily task rotating the API keys whose grace period is over (see ManagementKeySettings): until then,
 *  their owner can still rotate them. The new keys are never disclosed: rotation ends API access to every link of
 *  the key, so its reminder address, which the owner can no longer remove, is erased with it.
 * The keys are read and rotated by batches of BATCH_SIZE, the entity manager cleared after each one,
 *  so the memory used does not grow with their number: a rotated key expires months later and no longer
 *  matches the query, which reads the next batch from the start.
 *
 * @author Florian Trayon
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:api-keys-rotation', 'Rotates expired API keys for shortcut links.')]
final class LinkApiKeysRotation extends Command
{
    /**
     * Keys read, rotated and flushed at once.
     */
    private const int BATCH_SIZE = 100;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LinkApiKeyRepository $repository,
        private readonly ManagementKeys $managementKeys,
        private readonly InstanceSettingsRepository $settings
    ) {
        parent::__construct();
    }

    /**
     * Finds the keys whose grace period is over, BATCH_SIZE at most.
     *
     * @return LinkApiKey[]
     *
     * @author Florian Trayon
     */
    private function getExpiredApiKeys(): array
    {
        $graceDays = $this->settings->get()->links->managementKeys->graceDays;
        $graceStart = new DateTimeImmutable()->setTimestamp(time() - $graceDays * 86_400);
        $query = $this->repository->createQueryBuilder('key');
        $query->where($query->expr()->lte('key.expiresAt', ':graceStart'))
            ->setParameter('graceStart', $graceStart, Types::DATETIMETZ_IMMUTABLE)
            ->setMaxResults(self::BATCH_SIZE);

        /** @var LinkApiKey[] */
        return $query->getQuery()->getResult();
    }

    /**
     * Gives the key a new value and a new expiration date and erases its reminder address, without flushing it yet.
     *  The output names the key by its identifier only: its hash is a credential.
     * @throws RandomException
     *
     * @author Florian Trayon
     */
    private function rotateExpiredApiKey(SymfonyStyle $io, LinkApiKey $apiKey): void
    {
        $io->text(sprintf('Rotating API key \'%s\'...', $apiKey->id));

        $this->managementKeys->rotate($apiKey);
        $apiKey->clearReminder();

        $this->entityManager->persist($apiKey);
    }

    /**
     * Rotates every expired key, batch after batch, until a batch comes back short.
     * @throws UniqueConstraintViolationException|ORMException|RandomException
     *
     * @author Florian Trayon
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $count = 0;

        do {
            $apiKeys = $this->getExpiredApiKeys();

            foreach ($apiKeys as $apiKey) {
                $this->rotateExpiredApiKey($io, $apiKey);
            }

            $this->entityManager->flush();
            $this->entityManager->clear();

            $batchCount = count($apiKeys);
            $count += $batchCount;
        } while ($batchCount === self::BATCH_SIZE);

        $io->success(sprintf('Rotated %d expired API key(s).', $count));

        return Command::SUCCESS;
    }
}
