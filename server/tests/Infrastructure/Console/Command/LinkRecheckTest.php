<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of the `app:link-recheck` command on the fixtures.
 */
final class LinkRecheckTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testExecute(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        for ($index = 0; $index < 100; $index++) {
            $link = new Link();
            $link->url = sprintf('https://%s/page?token=%d', HttpClientResponseFactory::NOT_FOUND_HOST, $index);
            $link->slug = 'dead-' . $index;

            $entityManager->persist($link);
        }

        $entityManager->flush();

        $tester = new CommandTester(new Application($kernel)->find('app:link-recheck'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        $output = $tester->getDisplay();

        self::assertStringContainsString('dead-99', $output);
        self::assertStringNotContainsString('token=', $output);
        self::assertStringNotContainsString('test2', $output);
        self::assertStringContainsString('[OK] Checked 104 link(s): 100 no longer answer.', $output);
    }
}
