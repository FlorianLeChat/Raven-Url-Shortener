<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of the `app:api-keys-rotation` command on the fixtures, with the key of `test1` past its grace period
 *  and a reminder address, and the one of `test2` still in it.
 *
 * @author Florian Trayon
 */
final class LinkApiKeysRotationTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * Line naming a rotated key by its UUID alone.
     */
    private const string ROTATION_LINE = "/Rotating API key '[0-9a-f-]{36}'\.\.\./";

    public function testExecute(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $repository = $entityManager->getRepository(Link::class);
        $apiKey = $repository->findOneBy(['slug' => 'test1'])->apiKey;
        $apiKey->expiresAt = new DateTimeImmutable('-31 days');
        $apiKey->reminderEmail = 'owner@example.com';
        $repository->findOneBy(['slug' => 'test2'])->apiKey->expiresAt = new DateTimeImmutable('-10 days');
        $entityManager->flush();

        $command = $application->find('app:api-keys-rotation');
        $tester = new CommandTester($command);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        $output = $tester->getDisplay();

        self::assertMatchesRegularExpression(self::ROTATION_LINE, $output);
        self::assertStringContainsString('[OK] Rotated 1 expired API key(s).', $output);

        $entityManager->clear();

        self::assertNull($repository->findOneBy(['slug' => 'test1'])->apiKey->reminderEmail);
    }
}
