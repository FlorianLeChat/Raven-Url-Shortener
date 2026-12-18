<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use App\Tests\TestHelperTrait;
use Symfony\Component\Mime\Email;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Trust\Entity\TrustRequest;
use App\Infrastructure\Mailer\EmailRenderer;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Mailer\Exception\TransportException;
use App\Infrastructure\Console\Command\TrustRequestSummary;

/**
 * Tests of the `app:trust-requests-summary` command, on the fixtures with SMTP disabled, then with a mocked mailer
 *  for the branches sending an email.
 *
 * @author Claude
 */
final class TrustRequestSummaryTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * Creates the command with an entity manager answering the given number of pending requests.
     *
     * @author Claude
     */
    private function createCommand(int $requests, MailerInterface $mailer): TrustRequestSummary
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('count')->willReturn($requests);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        /** @var EmailRenderer $renderer */
        $renderer = self::getContainer()->get(EmailRenderer::class);

        /** @var TranslatorInterface $translator */
        $translator = self::getContainer()->get(TranslatorInterface::class);

        self::changeSmtp(true);

        return new TrustRequestSummary('en', $mailer, $renderer, $translator, $entityManager);
    }

    public function testExecuteWithoutRequestsOrSmtp(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $tester = new CommandTester(new Application($kernel)->find('app:trust-requests-summary'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('No trust requests found.', $tester->getDisplay());

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);

        self::assertNotNull($link);

        $entityManager->persist(new TrustRequest($link, 'My own video channel'));
        $entityManager->flush();

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Summary of 1 trust request(s)', $tester->getDisplay());
        self::assertStringContainsString('SMTP is disabled.', $tester->getDisplay());
    }

    public function testExecuteSendsEmail(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->with(self::callback(
            static fn (Email $email): bool => $email->getSubject() === '[DEV] 2 trust requests to review'
                && str_contains((string) $email->getHtmlBody(), '>2 trust requests to review</h1>')
                && str_contains((string) $email->getTextBody(), 'app:trust-request review <id> <accepted|rejected>')
        ));

        $tester = new CommandTester($this->createCommand(2, $mailer));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Email sent successfully.', $tester->getDisplay());
    }

    public function testExecuteWithMailerFailure(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('Connection refused'));

        $tester = new CommandTester($this->createCommand(1, $mailer));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Failed to send email: Connection refused', $tester->getDisplay());
    }
}
