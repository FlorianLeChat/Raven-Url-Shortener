<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use Doctrine\DBAL\Connection;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\LinkWebhook;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Link\Entity\LinkMqttBroker;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the `app:destination` command on the webhook and the MQTT broker of `link1`.
 */
final class DestinationCommandTest extends KernelTestCase
{
    use TestHelperTrait;

    private CommandTester $tester;

    private Connection $connection;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $this->tester = new CommandTester(new Application($kernel)->find('app:destination'));
        $this->connection = self::getContainer()->get(Connection::class);
    }

    /**
     * Identifier of the only destination of the class in the fixtures.
     *
     * @param class-string<LinkWebhook|LinkMqttBroker> $entityClass
     */
    private static function getDestinationId(string $entityClass): string
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        return (string) $entityManager->getRepository($entityClass)->findAll()[0]->id;
    }

    public function testListDestinations(): void
    {
        $this->connection->executeStatement(
            "UPDATE link SET api_key_id = (SELECT api_key_id FROM link WHERE slug = 'test1') WHERE slug = 'test4'"
        );
        $this->tester->execute(['action' => 'list']);

        $this->tester->assertCommandIsSuccessful();

        $output = $this->tester->getDisplay();

        self::assertStringContainsString('webhook to webhook.example.com', $output);
        self::assertStringContainsString('MQTT broker broker.example.com', $output);
        self::assertMatchesRegularExpression('/test[14] \(\+1\)/', $output);
        self::assertStringNotContainsString('/link1', $output);

        $this->connection->executeStatement('UPDATE link_webhook SET failures = 5');
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->tester->execute(['action' => 'list', '--disabled' => true]);

        $this->tester->assertCommandIsSuccessful();

        $output = $this->tester->getDisplay();

        self::assertStringContainsString('5 / 5', $output);
        self::assertStringNotContainsString('broker.example.com', $output);
    }

    public function testResetDestination(): void
    {
        $id = self::getDestinationId(LinkWebhook::class);

        $this->tester->execute(['action' => 'reset', 'id' => $id]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('has no failure to clear.', $this->tester->getDisplay());

        $this->connection->executeStatement('UPDATE link_webhook SET failures = 5');
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $this->tester->execute(['action' => 'reset', 'id' => $id]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString(
            'The webhook to webhook.example.com receives the events again.',
            $this->tester->getDisplay()
        );
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT failures FROM link_webhook'));

        $this->tester->execute(['action' => 'reset', 'id' => 'not-a-uuid']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString(
            'No webhook or MQTT broker has the identifier "not-a-uuid".',
            $this->tester->getDisplay()
        );
    }

    public function testPingDestination(): void
    {
        $this->tester->execute(['action' => 'ping', 'id' => self::getDestinationId(LinkMqttBroker::class)]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString(
            'The MQTT broker broker.example.com accepted the ping.',
            $this->tester->getDisplay()
        );

        $id = self::getDestinationId(LinkWebhook::class);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $url = sprintf('https://%s/webhook', HttpClientResponseFactory::NOT_FOUND_HOST);

        $this->connection->executeStatement('UPDATE link_webhook SET url = ?', [$url]);
        $entityManager->clear();
        $this->tester->execute(['action' => 'ping', 'id' => $id]);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('did not accept the ping.', $this->tester->getDisplay());

        $this->connection->executeStatement('UPDATE link_webhook SET url = ?', [self::LINK_WEBHOOK]);
        $entityManager->clear();

        for ($ping = 1; $ping <= 5; $ping++) {
            $this->tester->execute(['action' => 'ping', 'id' => $id]);
        }

        $this->tester->assertCommandIsSuccessful();
        self::assertCount(5, self::getWebhookRequests(self::LINK_WEBHOOK));

        $this->tester->execute(['action' => 'ping', 'id' => $id]);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('is rate limited: try again later.', $this->tester->getDisplay());
    }

    public function testUnknownAction(): void
    {
        $this->tester->execute(['action' => 'delete']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('Use one of: list, reset, ping.', $this->tester->getDisplay());
    }
}
