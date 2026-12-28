<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\AccessKey\Entity\AccessKey;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of the `app:access-key` command on the fixtures.
 */
final class AccessKeyCommandTest extends KernelTestCase
{
    use TestHelperTrait;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $this->tester = new CommandTester(new Application($kernel)->find('app:access-key'));
    }

    public function testCreateAccessKey(): void
    {
        $this->tester->execute([
            'action' => 'create',
            'target' => 'Partner',
            '--capability' => ['rate_limit_bypass', 'private_api'],
            '--origin' => ['https://partner.example.com'],
            '--expiration' => '+1 month'
        ]);

        $this->tester->assertCommandIsSuccessful();

        $output = $this->tester->getDisplay();

        self::assertStringContainsString('Access key "Partner" created', $output);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9+\/]{43}=\r?$/m', $output);

        $this->tester->execute(['action' => 'create', 'target' => 'Partner', '--capability' => ['superuser']]);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString(
            'capabilities: One or more of the given values is invalid.',
            $this->tester->getDisplay()
        );
    }

    public function testListAccessKeys(): void
    {
        $this->tester->execute(['action' => 'list']);

        $this->tester->assertCommandIsSuccessful();

        $output = $this->tester->getDisplay();

        self::assertStringContainsString('https://full.example.com', $output);
        self::assertStringContainsString('never', $output);
        self::assertStringNotContainsString('ysvT1q67SCh7h', $output);

        $this->tester->execute(['action' => 'list', '--expiring' => '200']);

        $output = $this->tester->getDisplay();

        self::assertStringContainsString('https://trusted.example.com', $output);
        self::assertStringNotContainsString('https://full.example.com', $output);
        self::assertStringNotContainsString('https://expired.example.com', $output);

        $this->tester->execute(['action' => 'list', '--expiring' => '30']);

        self::assertStringNotContainsString('https://trusted.example.com', $this->tester->getDisplay());
    }

    public function testRotateAccessKey(): void
    {
        $id = $this->getAccessKeyId('trusted');

        $this->tester->execute(['action' => 'rotate', 'target' => $id]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Access key "trusted" replaced', $this->tester->getDisplay());
        self::assertMatchesRegularExpression('/^[A-Za-z0-9+\/]{43}=\r?$/m', $this->tester->getDisplay());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $keys = $entityManager->getRepository(AccessKey::class)->findBy(['name' => 'trusted'], ['createdAt' => 'ASC']);

        self::assertCount(2, $keys);
        self::assertFalse($keys[0]->isActive());
        self::assertTrue($keys[1]->isActive());
        self::assertSame(['https://trusted.example.com'], $keys[1]->allowedOrigins);
        self::assertEquals($keys[0]->expiresAt, $keys[1]->expiresAt);

        $this->tester->execute(['action' => 'rotate', 'target' => $id]);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('already been revoked', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'rotate', 'target' => (string) $keys[1]->id, '--expiration' => '+2 years']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('expiresAt:', $this->tester->getDisplay());
    }

    public function testUpdateAccessKey(): void
    {
        $id = $this->getAccessKeyId('trusted');

        $this->tester->execute([
            'action' => 'update',
            'target' => $id,
            '--origin' => ['HTTPS://New.Example.com/'],
            '--expiration' => '',
            '--name' => 'Partner'
        ]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Access key "Partner" updated.', $this->tester->getDisplay());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $accessKey = $entityManager->getRepository(AccessKey::class)->find($id);

        self::assertSame('Partner', $accessKey?->name);
        self::assertSame(['https://new.example.com'], $accessKey?->allowedOrigins);
        self::assertSame(['trusted_links'], $accessKey?->capabilities);
        self::assertNull($accessKey?->expiresAt);
    }

    /**
     * A rotated key keeps its tools, and an empty option lifts the limit.
     */
    public function testLimitTools(): void
    {
        $id = $this->getAccessKeyId('trusted');

        $this->tester->execute(['action' => 'update', 'target' => $id, '--tool' => ['get_link', 'list_links']]);
        $this->tester->assertCommandIsSuccessful();
        $this->tester->execute(['action' => 'rotate', 'target' => $id]);
        $this->tester->execute(['action' => 'list', '--expiring' => '200']);
        self::assertStringContainsString('get_link, list_links', $this->tester->getDisplay());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $keys = $entityManager->getRepository(AccessKey::class)->findBy(['name' => 'trusted'], ['createdAt' => 'ASC']);

        $this->tester->execute(['action' => 'update', 'target' => (string) $keys[1]->id, '--tool' => ['']]);
        $this->tester->execute(['action' => 'list', '--expiring' => '200']);
        self::assertStringNotContainsString('get_link', $this->tester->getDisplay());
        self::assertStringContainsString('all', $this->tester->getDisplay());
    }

    public function testRevokeAccessKey(): void
    {
        $id = $this->getAccessKeyId('full');

        $this->tester->execute(['action' => 'revoke', 'target' => $id]);

        $this->tester->assertCommandIsSuccessful();

        $this->tester->execute(['action' => 'revoke', 'target' => $id]);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('already been revoked', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'revoke', 'target' => 'not-a-uuid']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('No access key has the identifier "not-a-uuid".', $this->tester->getDisplay());
    }

    public function testUnknownAction(): void
    {
        $this->tester->execute(['action' => 'delete']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString(
            'Use one of: create, list, rotate, update, revoke.',
            $this->tester->getDisplay()
        );
    }

    /**
     * Identifier of a key of the fixtures, found by its name.
     */
    private function getAccessKeyId(string $name): string
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        return (string) $entityManager->getRepository(AccessKey::class)->findOneBy(['name' => $name])?->id;
    }
}
