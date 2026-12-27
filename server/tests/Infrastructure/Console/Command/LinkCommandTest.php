<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\MessengerWorkerRunner;
use Symfony\Component\Console\Command\Command;
use App\Infrastructure\Messaging\LinkEventNotifier;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use App\Infrastructure\Persistence\Repository\DoctrineLinkRepository;

/**
 * Tests of the `app:link` command on the fixtures.
 */
final class LinkCommandTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * Run of spaces and line breaks, which SymfonyStyle inserts to fit a block to the terminal width.
     */
    private const string WHITESPACE = '/\s+/';

    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $this->tester = new CommandTester(new Application($kernel)->find('app:link'));
    }

    /**
     * Delivers the events the command queued and returns those the webhook of `link1` received.
     *
     * @return string[]
     */
    private static function deliverLinkEvents(): array
    {
        self::getContainer()->get(LinkEventNotifier::class)->dispatchQueuedEvents();
        self::getContainer()->get(MessengerWorkerRunner::class)->consume();

        return self::getWebhookEvents(self::LINK_WEBHOOK);
    }

    /**
     * Finds a link by its slug.
     */
    private static function findLink(string $slug): ?Link
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        return $entityManager->getRepository(Link::class)->findOneBy(['slug' => $slug]);
    }

    public function testShowLink(): void
    {
        $this->tester->execute(['action' => 'show', 'target' => 'test1']);

        $this->tester->assertCommandIsSuccessful();

        $output = $this->tester->getDisplay();

        self::assertStringContainsString('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $output);
        self::assertStringContainsString('webhook to webhook.example.com, MQTT broker broker.example.com', $output);
        self::assertStringNotContainsString('/link1', $output);

        $this->tester->execute(['action' => 'show', 'target' => '0196cb17-b0f8-7e9c-b381-ef17aa05f3d7']);

        $this->tester->assertCommandIsSuccessful();
        self::assertMatchesRegularExpression('/Password\s+yes/', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'show', 'target' => 'unknown']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('No link has the slug or identifier "unknown".', $this->tester->getDisplay());
    }

    public function testModerateLink(): void
    {
        $this->tester->execute(['action' => 'disable', 'target' => 'test1']);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString(
            'Link "test1" to www.youtube.com is now disabled.',
            $this->tester->getDisplay()
        );

        $this->tester->execute(['action' => 'disable', 'target' => 'test1']);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Link "test1" is already disabled.', $this->tester->getDisplay());

        self::findLink('test1')?->setEnabled(true, true);
        self::findLink('test1')?->setEnabled(false, false);
        $this->tester->execute(['action' => 'disable', 'target' => 'test1']);

        self::assertStringContainsString('is now disabled.', $this->tester->getDisplay());
        self::assertTrue(self::findLink('test1')?->moderation->disabledByAdmin);

        foreach (['enable', 'trust', 'untrust'] as $action) {
            $this->tester->execute(['action' => $action, 'target' => 'test1']);

            $this->tester->assertCommandIsSuccessful();
        }

        $this->tester->execute(['action' => 'trust', 'target' => 'test4']);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Link "test4" is already trusted.', $this->tester->getDisplay());

        $events = ['link.updated', 'link.updated', 'link.updated', 'link.trusted', 'link.updated'];

        self::assertSame($events, self::deliverLinkEvents());

        $link = self::findLink('test1');

        self::assertTrue($link?->enabled);
        self::assertFalse($link?->trust->granted);
    }

    public function testDeleteLink(): void
    {
        $this->tester->setInputs(['no']);
        $this->tester->execute(['action' => 'delete', 'target' => 'test1']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('Deletion cancelled.', $this->tester->getDisplay());

        $this->tester->setInputs(['yes']);
        $this->tester->execute(['action' => 'delete', 'target' => 'test2']);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Link "test2" deleted.', $this->tester->getDisplay());
        self::assertNull(self::findLink('test2'));
    }

    public function testReleaseSlug(): void
    {
        $repository = self::getContainer()->get(DoctrineLinkRepository::class);
        $link = self::findLink('test2');

        self::assertNotNull($link);

        $repository->remove($link);

        self::assertTrue($repository->isSlugTaken('test2'));

        $this->tester->execute(['action' => 'release', 'target' => 'test2']);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('A link can take the slug "test2" again.', $this->tester->getDisplay());
        self::assertFalse($repository->isSlugTaken('test2'));

        $this->tester->execute(['action' => 'release', 'target' => 'test2']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('No link gave up the slug "test2".', $this->tester->getDisplay());
    }

    public function testSearchLinks(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $urls = ['https://m.youtube.com/watch', 'https://notyoutube.com/', 'https://youtube.com.evil.net/'];

        foreach ($urls as $index => $url) {
            $link = new Link();
            $link->url = $url;
            $link->slug = 'search-' . $index;

            $entityManager->persist($link);
        }

        $entityManager->flush();

        $this->tester->execute(['action' => 'search', 'target' => 'YouTube.com']);

        $this->tester->assertCommandIsSuccessful();

        $output = $this->tester->getDisplay();

        self::assertStringContainsString('m.youtube.com', $output);
        self::assertStringNotContainsString('watch?v=', $output);
        self::assertStringNotContainsString('notyoutube.com', $output);
        self::assertStringNotContainsString('evil.net', $output);
        self::assertStringContainsString('Found 6 link(s) to youtube.com.', $output);

        $this->tester->execute(['action' => 'search', 'target' => 'youtube.com', '--disable' => true]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Disabled 6 of the 6 link(s) to youtube.com.', $this->tester->getDisplay());

        $this->tester->execute(['action' => 'search', 'target' => '%.com']);

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('"%.com" is not a host, such as example.com.', $this->tester->getDisplay());
    }

    public function testUnknownAction(): void
    {
        $this->tester->execute(['action' => 'rename', 'target' => 'test1']);

        $display = (string) preg_replace(self::WHITESPACE, ' ', $this->tester->getDisplay());

        self::assertSame(Command::FAILURE, $this->tester->getStatusCode());
        self::assertStringContainsString('Use one of: show, disable, enable, trust, untrust, delete, search, release.', $display);
    }
}
