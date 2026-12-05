<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Command;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Type;
use App\Infrastructure\Security\SecretBox;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Encrypts the webhook secrets and the MQTT broker passwords stored in clear before their encryption
 *  (see SecretBox). The `migration` service runs it at each deployment, after the migrations: it encrypts
 *  nothing twice, and stops the deployment when `ENCRYPTION_KEY` is empty.
 * It works on the rows rather than the entities: an entity holds the clear value either way, so Doctrine
 *  would see no change to write.
 */
#[AsCommand('app:link-secrets-encrypt', 'Encrypts the link secrets still stored in clear.')]
final class LinkSecretsEncryption extends Command
{
    /**
     * Encrypted column of each table.
     */
    public const array COLUMNS = ['link_webhook' => 'secret', 'link_mqtt_broker' => 'password'];

    /**
     * End of the query reading the values of a column still stored in clear, the table as `%1$s` and the column
     *  as `%2$s`, with the `:prefix` of the encrypted values. StatusCommand counts them with it.
     */
    public const string CLEAR_VALUES = 'FROM %1$s WHERE %2$s IS NOT NULL AND %2$s NOT LIKE :prefix';

    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    /**
     * Encrypts the values of the column still stored in clear, row by row.
     * @return int Number of values encrypted.
     * @throws Exception
     */
    private function encryptColumn(string $table, string $column): int
    {
        $uuidType = Type::getType(UuidType::NAME);
        $platform = $this->connection->getDatabasePlatform();
        $sql = sprintf('SELECT id, %2$s ' . self::CLEAR_VALUES, $table, $column);
        $clearValues = $this->connection->fetchAllKeyValue($sql, ['prefix' => SecretBox::PREFIX . '%']);

        foreach ($clearValues as $id => $value) {
            $this->connection->update(
                $table,
                [$column => $value],
                ['id' => $uuidType->convertToPHPValue($id, $platform)],
                [$column => EncryptedStringType::NAME, 'id' => UuidType::NAME]
            );
        }

        return count($clearValues);
    }

    /**
     * @throws Exception
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!EncryptedStringType::hasSecretBox()) {
            $io->error('ENCRYPTION_KEY must be set to encrypt the link secrets.');

            return Command::FAILURE;
        }

        $count = 0;

        foreach (self::COLUMNS as $table => $column) {
            $count += $this->encryptColumn($table, $column);
        }

        $io->success(sprintf('Encrypted %d link secret(s).', $count));

        return Command::SUCCESS;
    }
}
