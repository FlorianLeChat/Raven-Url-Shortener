<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use Doctrine\DBAL\Connection;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\LinkWebhook;
use Doctrine\ORM\EntityManagerInterface;
use App\Infrastructure\Security\SecretBox;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of the `app:link-secrets-encrypt` command on the fixtures.
 */
final class LinkSecretsEncryptionTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * Runs the command on a new kernel and returns its tester.
     */
    private function runCommand(): CommandTester
    {
        $tester = new CommandTester(new Application(self::bootKernel())->find('app:link-secrets-encrypt'));
        $tester->execute([]);

        return $tester;
    }

    public function testExecute(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        /** @var Connection $connection */
        $connection = self::getContainer()->get(Connection::class);

        self::assertStringStartsWith(SecretBox::PREFIX, $connection->fetchOne('SELECT secret FROM link_webhook'));
        self::assertStringStartsWith(SecretBox::PREFIX, $connection->fetchOne('SELECT password FROM link_mqtt_broker'));

        $connection->executeStatement("UPDATE link_webhook SET secret = 'webhook_secret'");
        $connection->executeStatement("UPDATE link_mqtt_broker SET password = 'password'");

        $tester = $this->runCommand();

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('[OK] Encrypted 2 link secret(s).', $tester->getDisplay());
        self::assertStringStartsWith(SecretBox::PREFIX, $connection->fetchOne('SELECT secret FROM link_webhook'));

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        self::assertSame('webhook_secret', $entityManager->getRepository(LinkWebhook::class)->findAll()[0]->secret);
        self::assertStringContainsString('[OK] Encrypted 0 link secret(s).', $this->runCommand()->getDisplay());
    }

    public function testExecuteWithoutKey(): void
    {
        $key = $_ENV['ENCRYPTION_KEY'];
        $_SERVER['ENCRYPTION_KEY'] = $_ENV['ENCRYPTION_KEY'] = '';

        try {
            $tester = $this->runCommand();
        } finally {
            $_SERVER['ENCRYPTION_KEY'] = $_ENV['ENCRYPTION_KEY'] = $key;
        }

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('ENCRYPTION_KEY must be set to encrypt the link secrets.', $tester->getDisplay());
    }
}
