<?php

declare(strict_types=1);

namespace App\Infrastructure\Command;

use DateTime;
use Random\RandomException;
use Doctrine\DBAL\Types\Types;
use App\Domain\Entity\LinkApiKey;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\Factory\LinkApiKeyFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use App\Infrastructure\Repository\LinkApiKeyRepository;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Daily task rotating the API keys expired for more than a day.
 * The new keys are never disclosed: rotation ends API access to the links.
 * The keys are read and rotated by batches of BATCH_SIZE, the entity manager cleared after each one,
 *  so the memory used does not grow with their number: a rotated key expires months later and no longer
 *  matches the query, which reads the next batch from the start.
 */
#[AsPeriodicTask('1 day', from: 'midnight', schedule: 'raven')]
#[AsCommand('app:api-keys-rotation', 'Rotates expired API keys for shortcut links.')]
final class LinkApiKeysRotation extends Command
{
    /**
     * Keys read, rotated and flushed at once.
     */
    private const int BATCH_SIZE = 100;

    private readonly LinkApiKeyRepository $repository;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        $this->repository = $this->entityManager->getRepository(LinkApiKey::class);

        parent::__construct();
    }

    /**
     * Finds the keys whose expiration date is more than a day old, BATCH_SIZE at most.
     *
     * @return LinkApiKey[]
     */
    private function getExpiredApiKeys(): array
    {
        $query = $this->repository->createQueryBuilder('key');
        $query->where($query->expr()->lte('key.expiresAt', ':oneDayAgo'))
            ->setParameter('oneDayAgo', new DateTime('-1 day'), Types::DATETIME_MUTABLE)
            ->setMaxResults(self::BATCH_SIZE);

        /** @var LinkApiKey[] */
        return $query->getQuery()->getResult();
    }

    /**
     * Gives the key a new value and a new expiration date, without flushing it yet. The output names the key
     *  by its identifier only: its hash is a credential.
     * @throws RandomException
     */
    private function rotateExpiredApiKey(SymfonyStyle $io, LinkApiKey $apiKey): void
    {
        $io->text(sprintf('Rotating API key \'%s\'...', $apiKey->id));

        $apiKey = LinkApiKeyFactory::rotate($apiKey);

        $this->entityManager->persist($apiKey);
    }

    /**
     * Rotates every expired key, batch after batch, until a batch comes back short.
     * @throws UniqueConstraintViolationException|ORMException|RandomException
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
