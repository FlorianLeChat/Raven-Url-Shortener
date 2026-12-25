<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Mailer;

use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\SecretKey;
use Symfony\Component\Mime\Email;
use App\Domain\Link\Entity\LinkApiKey;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Envelope;
use App\Infrastructure\Mailer\EmailRenderer;
use Symfony\Component\Mailer\MailerInterface;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use App\Infrastructure\Mailer\ReminderEmailMailer;
use App\Infrastructure\Messaging\SendApiKeyReminder;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Infrastructure\Mailer\ReminderConfirmationBatch;
use App\Infrastructure\Messaging\SendReminderConfirmation;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use App\Infrastructure\Persistence\Repository\LinkApiKeyRepository;

/**
 * Tests of ReminderEmailMailer on the key of `test1`, with the translator and the templates of the container,
 *  a mocked mailer, and the messages handed to Messenger kept in `$dispatched` instead of being queued.
 *
 * @author Claude
 */
final class ReminderEmailMailerTest extends KernelTestCase
{
    use TestHelperTrait;

    private const string TOKEN = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    /**
     * @var object[] Messages the mailer handed to Messenger, in order.
     */
    private array $dispatched = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::loadFixtures(self::bootKernel()->getProjectDir());
    }

    /**
     * Gives the keys of `test1` and `test2` a reminder address waiting for TOKEN, as one confirmation groups them,
     *  in the given language, and returns the key of `test1`.
     *
     * @author Claude
     */
    private function requestReminder(string $locale): LinkApiKey
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $links = $entityManager->getRepository(Link::class)->findBy(['slug' => ['test1', 'test2']], ['slug' => 'ASC']);

        foreach ($links as $link) {
            $link->apiKey->reminderEmail = 'owner@example.com';
            $link->apiKey->reminderLocale = $locale;
            $link->apiKey->reminderToken = SecretKey::hash(self::TOKEN);
            $link->apiKey->reminderRequestedAt = new DateTimeImmutable();
        }

        $entityManager->flush();

        return $links[0]->apiKey;
    }

    /**
     * Creates the mailer, SMTP turned on or off and the address of the website set in the settings of the instance.
     *
     * @author Claude
     */
    private function createMailer(
        bool $isSmtpEnabled,
        string $siteUrl,
        MailerInterface $mailer,
        LoggerInterface $logger
    ): ReminderEmailMailer {
        self::changeSmtp($isSmtpEnabled);
        self::changeSettings(static function (InstanceSettings $settings) use ($siteUrl): void {
            $settings->website->frontendUrl = $siteUrl;
        });

        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->dispatched[] = $message;

            return new Envelope($message);
        });

        return new ReminderEmailMailer(
            $logger,
            $mailer,
            self::getContainer()->get(EmailRenderer::class),
            self::getContainer()->get(TranslatorInterface::class),
            $bus,
            self::getContainer()->get(LinkApiKeyRepository::class),
            new ReminderConfirmationBatch(new ArrayAdapter(), new RateLimiterFactory([
                'id' => 'reminder_confirmation',
                'policy' => 'fixed_window',
                'limit' => 1,
                'interval' => '1 day'
            ], new InMemoryStorage())),
            self::getContainer()->get(InstanceSettingsRepository::class)
        );
    }

    public function testSendConfirmationAndReminder(): void
    {
        $emails = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->exactly(2))->method('send')->willReturnCallback(
            static function (Email $email) use (&$emails): void {
                $emails[] = $email;
            }
        );

        $logger = $this->createStub(LoggerInterface::class);
        $service = $this->createMailer(true, 'https://raven.example.org/shortener/', $mailer, $logger);
        $apiKey = $this->requestReminder('en');

        self::assertTrue($service->isAvailable());
        self::assertTrue($service->canConfirm('owner@example.com'));

        $service->queueConfirmation($apiKey, self::TOKEN);
        $service->queueReminder($apiKey);

        self::assertSame(SecretKey::hash(self::TOKEN), $service->findQueuedToken('Owner@Example.com'));
        self::assertNull($service->findQueuedToken('other@example.com'));
        self::assertFalse($service->canConfirm('Owner+again@example.com'));
        self::assertTrue($service->canConfirm('other@example.com'));

        $service->dispatchQueuedEmails();
        $service->sendConfirmation($this->dispatched[0]);
        $service->sendConfirmation(new SendReminderConfirmation($apiKey->id, str_repeat('0', 64)));

        $apiKey->reminderLocale = 'fr';
        $apiKey->reminderConfirmedAt = new DateTimeImmutable();
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $service->queueReminder($apiKey);
        $service->dispatchQueuedEmails();
        $service->sendReminder($this->dispatched[1]);
        $service->sendReminder(new SendApiKeyReminder($apiKey->id, new DateTimeImmutable('+1 year')));

        self::assertCount(2, $this->dispatched);
        self::assertSame('owner@example.com', $emails[0]->getTo()[0]->getAddress());
        self::assertSame('[DEV] Confirm the reminders of 2 links', $emails[0]->getSubject());
        self::assertStringContainsString(
            'href="https://raven.example.org/shortener/reminder#' . self::TOKEN . '"',
            (string) $emails[0]->getHtmlBody()
        );
        self::assertStringContainsString('after 7 days without confirmation', (string) $emails[0]->getTextBody());
        self::assertStringContainsString('Links: test1, test2', (string) $emails[0]->getTextBody());
        self::assertSame('[DEV] La clé de gestion de « test1 » expire bientôt', $emails[1]->getSubject());
        self::assertStringContainsString(
            'Ouvrir la page de gestion : https://raven.example.org/shortener/manage?link=test1',
            (string) $emails[1]->getTextBody()
        );
        self::assertStringNotContainsString('youtube', (string) $emails[1]->getTextBody());
        self::assertFalse($this->createMailer(true, '', $mailer, $logger)->isAvailable());
    }

    public function testDispatchWithoutSmtp(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->never())->method('send');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $service = $this->createMailer(false, 'https://raven.example.org/shortener', $mailer, $logger);
        $apiKey = $this->requestReminder('en');
        $service->queueConfirmation($apiKey, self::TOKEN);
        $service->dispatchQueuedEmails();
        $service->sendReminder(new SendApiKeyReminder($apiKey->id, $apiKey->expiresAt));

        self::assertFalse($service->isAvailable());
        self::assertSame([], $this->dispatched);
    }
}
