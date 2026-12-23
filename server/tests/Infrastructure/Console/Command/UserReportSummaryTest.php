<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use App\Tests\TestHelperTrait;
use Symfony\Component\Mime\Email;
use App\Domain\Link\Entity\Link;
use App\Domain\Report\Enum\ReportSource;
use Doctrine\ORM\EntityManagerInterface;
use App\Infrastructure\Mailer\EmailRenderer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use App\Domain\Report\Factory\ReportFactory;
use App\Infrastructure\Console\Command\UserReportSummary;
use Symfony\Component\Mailer\Exception\TransportException;
use App\Infrastructure\Persistence\Repository\DoctrineReportRepository;

/**
 * Tests of the `app:reports-summary` command, on the fixtures with SMTP disabled,
 *  then with a mocked mailer for the branches sending an email.
 *
 * @author Florian Trayon
 */
final class UserReportSummaryTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * Creates the command on a database holding the given number of pending reports only, each filed by the source
     *  against a link of its own: `suspect-0`, `suspect-1`...
     */
    private function createCommand(
        int $reports,
        MailerInterface $mailer,
        ReportSource $source = ReportSource::Visitor
    ): UserReportSummary {
        self::loadFixtures(self::bootKernel()->getProjectDir());

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getConnection()->executeStatement('DELETE FROM report');

        for ($index = 0; $index < $reports; $index++) {
            $link = new Link();
            $link->url = 'https://www.example.com/';
            $link->slug = 'suspect-' . $index;

            $report = ReportFactory::create($link, 'Phishing page');
            $report->source = $source;

            $entityManager->persist($link);
            $entityManager->persist($report);
        }

        $entityManager->flush();

        /** @var DoctrineReportRepository $repository */
        $repository = self::getContainer()->get(DoctrineReportRepository::class);

        /** @var EmailRenderer $renderer */
        $renderer = self::getContainer()->get(EmailRenderer::class);

        /** @var TranslatorInterface $translator */
        $translator = self::getContainer()->get(TranslatorInterface::class);

        self::changeSmtp(true);

        return new UserReportSummary('en', $mailer, $renderer, $translator, $repository);
    }

    public function testExecuteWithSmtpDisabled(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);

        self::loadFixtures($kernel->getProjectDir());

        $command = $application->find('app:reports-summary');
        $tester = new CommandTester($command);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        $output = $tester->getDisplay();

        self::assertStringContainsString('Summary of 1 user report(s)', $output);
        self::assertStringContainsString('SMTP is disabled.', $output);
    }

    public function testExecuteWithoutReports(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->never())->method('send');

        $tester = new CommandTester($this->createCommand(0, $mailer));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('No user reports found.', $tester->getDisplay());
    }

    public function testExecuteSendsEmail(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->with(self::callback(
            static fn (Email $email): bool => $email->getSubject() === '[DEV] 2 reports to review'
                && $email->getTo()[0]->getAddress() === 'admin@domain.com'
                && str_contains((string) $email->getHtmlBody(), '>2 reports to review</h1>')
                && str_contains((string) $email->getTextBody(), 'app:report review <id> <accepted|rejected>')
                && !str_contains((string) $email->getTextBody(), 'Google Safe Browsing')
        ));

        $tester = new CommandTester($this->createCommand(2, $mailer));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Email sent successfully.', $tester->getDisplay());
    }

    public function testExecuteListsSuspectedLinks(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->with(self::callback(
            static fn (Email $email): bool => str_contains((string) $email->getHtmlBody(), 'suspect-19... (+2)')
                && str_contains((string) $email->getTextBody(), 'Links suspected by Google Safe Browsing: suspect-')
        ));

        $tester = new CommandTester($this->createCommand(22, $mailer, ReportSource::SafeBrowsing));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
    }

    public function testExecuteWithMailerFailure(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('Connection refused'));

        $tester = new CommandTester($this->createCommand(1, $mailer));
        $status = $tester->execute([]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Failed to send email: Connection refused', $tester->getDisplay());
    }
}
