<?php

declare(strict_types=1);

namespace App\Tests\Action\Reminder;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tests of `POST /v1/reminder-email/confirm`, on the keys of `test1` and `test2` given a reminder address waiting
 *  for one confirmation.
 *
 * @author Claude
 */
final class ConfirmReminderEmailActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const string TOKEN = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Gives the keys of `test1` and `test2` a reminder address requested at the given date, waiting for TOKEN.
     *
     * @author Claude
     */
    private function requestReminder(string $requestedAt): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($entityManager->getRepository(Link::class)->findBy(['slug' => ['test1', 'test2']]) as $link) {
            $link->apiKey->reminderEmail = 'owner@example.com';
            $link->apiKey->reminderLocale = 'fr';
            $link->apiKey->reminderToken = SecretKey::hash(self::TOKEN);
            $link->apiKey->reminderRequestedAt = new DateTimeImmutable($requestedAt);
        }

        $entityManager->flush();
    }

    /**
     * Sends the token and expects the status.
     *
     * @author Claude
     */
    private function confirm(string $token, int $status): void
    {
        $this->client->request(
            'POST',
            '/v1/reminder-email/confirm',
            server: self::JSON_HEADERS,
            content: json_encode(['token' => $token], JSON_THROW_ON_ERROR)
        );

        self::assertResponseStatusCodeSame($status);
    }

    public function testConfirmReminderEmail(): void
    {
        $this->requestReminder('-1 day');
        $this->confirm('not-a-token', Response::HTTP_NOT_FOUND);

        self::assertErrorBody(
            '{"code":404,"message":"This confirmation link is invalid or has expired. Set the reminder email again to receive a new one."}',
            $this->client->getResponse()->getContent()
        );

        $this->confirm(self::TOKEN, Response::HTTP_NO_CONTENT);
        $this->confirm(self::TOKEN, Response::HTTP_NOT_FOUND);

        $this->client->request('GET', '/v1/link/test1/manage', server: [
            'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
        ]);

        $options = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['options'];

        self::assertSame(['email' => 'owner@example.com', 'confirmed' => true], $options['reminder']);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test2']);

        self::assertTrue($link->apiKey->hasConfirmedReminder());

        $this->requestReminder('-8 days');
        $this->confirm(self::TOKEN, Response::HTTP_NOT_FOUND);
    }
}
