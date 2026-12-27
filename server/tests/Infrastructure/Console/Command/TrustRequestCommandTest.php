<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Trust\Entity\TrustRequest;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the `app:trust-request` command on a pending request of `test1`.
 *
 * @author Claude
 */
final class TrustRequestCommandTest extends KernelTestCase
{
    use TestHelperTrait;

    private CommandTester $tester;

    private TrustRequest $request;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1']);

        self::assertNotNull($link);

        $this->request = new TrustRequest($link, 'My own video channel');

        $entityManager->persist($this->request);
        $entityManager->flush();

        $this->tester = new CommandTester(new Application($kernel)->find('app:trust-request'));
    }

    public function testListTrustRequests(): void
    {
        $this->tester->execute(['action' => 'list']);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('www.youtube.com', $this->tester->getDisplay());
        self::assertStringContainsString('My own video channel', $this->tester->getDisplay());
        self::assertStringContainsString('Page 1, total: 1.', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'list', '--page' => '2']);

        self::assertStringNotContainsString('test1', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'list', '--page' => 'last']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('from 1 to 1000000.', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'list', '--status' => 'accepted']);

        self::assertStringNotContainsString('test1', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'list', '--status' => 'all']);

        self::assertStringContainsString('test1', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'list', '--status' => 'unknown']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('Unknown status "unknown".', $this->tester->getDisplay());
    }

    public function testReviewTrustRequest(): void
    {
        $id = (string) $this->request->id;

        $this->tester->execute(['action' => 'review', 'id' => 'not-a-uuid', 'decision' => 'accepted']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('No trust request has the identifier "not-a-uuid".', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'review', 'id' => $id, 'decision' => 'pending']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('The decision must be accepted or rejected.', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'review', 'id' => $id, 'decision' => 'accepted']);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString(sprintf('Trust request %s accepted.', $id), $this->tester->getDisplay());
        self::assertTrue($this->request->link->trust->granted);

        $this->tester->execute(['action' => 'review', 'id' => $id, 'decision' => 'rejected']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('has already reviewed', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'delete']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('Use one of: list, review.', $this->tester->getDisplay());
    }
}
