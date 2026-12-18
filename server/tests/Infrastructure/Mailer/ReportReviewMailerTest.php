<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Mailer;

use IntlDateFormatter;
use Psr\Log\LoggerInterface;
use App\Tests\TestHelperTrait;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use Symfony\Component\Mime\Email;
use App\Domain\Report\Entity\Report;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Envelope;
use App\Domain\Report\Factory\ReportFactory;
use App\Infrastructure\Mailer\EmailRenderer;
use Symfony\Component\Mailer\MailerInterface;
use App\Infrastructure\Mailer\ReportReviewMailer;
use App\Infrastructure\Messaging\SendReportOutcome;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use App\Infrastructure\Persistence\Repository\DoctrineReportRepository;

/**
 * Tests of ReportReviewMailer on the fixtures, with the translator and the templates of the container,
 *  a mocked mailer, and the messages handed to Messenger kept in `$dispatched` instead of being queued.
 */
final class ReportReviewMailerTest extends KernelTestCase
{
    use TestHelperTrait;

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
     * Saves a report of the `test3` link, reviewed with the given decision.
     */
    private function createReviewedReport(ReportStatus $status, ?string $email, string $locale): Report
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test3']);
        $report = ReportFactory::review(ReportFactory::create($link, 'Phishing page', $email, $locale), $status);

        $entityManager->persist($report);
        $entityManager->flush();

        return $report;
    }

    /**
     * Creates the mailer service, SMTP turned on or off in the settings of the instance.
     */
    private function createMailer(bool $isSmtpEnabled, MailerInterface $mailer, LoggerInterface $logger): ReportReviewMailer
    {
        self::changeSmtp($isSmtpEnabled);

        /** @var EmailRenderer $renderer */
        $renderer = self::getContainer()->get(EmailRenderer::class);

        /** @var TranslatorInterface $translator */
        $translator = self::getContainer()->get(TranslatorInterface::class);

        /** @var DoctrineReportRepository $repository */
        $repository = self::getContainer()->get(DoctrineReportRepository::class);

        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->dispatched[] = $message;

            return new Envelope($message);
        });

        return new ReportReviewMailer(
            $logger,
            $mailer,
            $renderer,
            $translator,
            $bus,
            $repository
        );
    }

    public function testSendOutcomeInReporterLocale(): void
    {
        $emails = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->exactly(2))->method('send')->willReturnCallback(
            static function (Email $email) use (&$emails): void {
                $emails[] = $email;
            }
        );

        $service = $this->createMailer(true, $mailer, $this->createStub(LoggerInterface::class));
        $service->queueOutcome($this->createReviewedReport(ReportStatus::Accepted, 'jane.doe@domain.com', 'en'));
        $service->queueOutcome($this->createReviewedReport(ReportStatus::Rejected, 'jane.doe@domain.com', 'fr'));
        $service->dispatchQueuedOutcomes();
        $service->dispatchQueuedOutcomes();

        self::assertCount(2, $this->dispatched);

        foreach ($this->dispatched as $outcome) {
            self::assertInstanceOf(SendReportOutcome::class, $outcome);

            $service->sendOutcome($outcome);
        }

        $dateFormatter = new IntlDateFormatter('fr', IntlDateFormatter::LONG, IntlDateFormatter::NONE);
        $logo = $emails[0]->getAttachments()[0];

        self::assertSame('jane.doe@domain.com', $emails[0]->getTo()[0]->getAddress());
        self::assertSame('[DEV] Well spotted: "test3" is disabled', $emails[0]->getSubject());
        self::assertStringContainsString('This email comes from the phpunit environment.', (string) $emails[0]->getHtmlBody());
        self::assertStringStartsWith('This email comes from the phpunit environment.', (string) $emails[0]->getTextBody());
        self::assertStringContainsString('<html lang="en">', (string) $emails[0]->getHtmlBody());
        self::assertStringContainsString('Well spotted, thank you!', (string) $emails[0]->getHtmlBody());
        self::assertStringContainsString('>test3</code>', (string) $emails[0]->getHtmlBody());
        self::assertStringContainsString('src="cid:raven.png"', (string) $emails[0]->getHtmlBody());
        self::assertStringContainsString('href="https://raven.example.org/shortener"', (string) $emails[0]->getHtmlBody());
        self::assertSame(['raven.png', 'inline'], [$logo->getFilename(), $logo->getDisposition()]);
        self::assertStringContainsString('Link: test3', (string) $emails[0]->getTextBody());
        self::assertStringContainsString('Next step: Nothing else to do.', (string) $emails[0]->getTextBody());
        self::assertSame('[DEV] Signalement examiné : « test3 » reste accessible', $emails[1]->getSubject());
        self::assertStringContainsString('<html lang="fr">', (string) $emails[1]->getHtmlBody());
        self::assertStringContainsString('Lien : test3', (string) $emails[1]->getTextBody());
        self::assertStringContainsString('Examiné le : ' . $dateFormatter->format(time()), (string) $emails[1]->getTextBody());
        self::assertStringContainsString('répondez à ce courriel', (string) $emails[1]->getTextBody());
    }

    public function testSendOutcomeWithoutEmailOrSmtp(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->never())->method('send');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        $anonymous = $this->createMailer(true, $mailer, $logger);
        $anonymous->queueOutcome($this->createReviewedReport(ReportStatus::Accepted, null, 'en'));
        $anonymous->dispatchQueuedOutcomes();
        $anonymous->sendOutcome(new SendReportOutcome(Uuid::v7()));

        $smtpDisabled = $this->createMailer(false, $mailer, $logger);
        $smtpDisabled->queueOutcome($this->createReviewedReport(ReportStatus::Accepted, 'jane.doe@domain.com', 'en'));
        $smtpDisabled->dispatchQueuedOutcomes();

        self::assertSame([], $this->dispatched);
    }

    public function testSendOutcomeWithMailerFailure(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('Connection refused'));

        $service = $this->createMailer(true, $mailer, $this->createStub(LoggerInterface::class));
        $report = $this->createReviewedReport(ReportStatus::Rejected, 'jane.doe@domain.com', 'en');

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Connection refused');

        $service->sendOutcome(new SendReportOutcome($report->id));
    }
}
