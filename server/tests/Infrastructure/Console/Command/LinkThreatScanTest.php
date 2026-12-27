<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Domain\Report\Entity\Report;
use App\Domain\Link\Enum\TrustSource;
use App\Domain\Report\Enum\ReportSource;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Report\Factory\ReportFactory;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\Console\Command\Command;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the `app:link-threat-scan` command on the fixtures, whose `test1` and `test5` are enabled, not trusted and not
 *  reported.
 *
 * @author Claude
 */
final class LinkThreatScanTest extends KernelTestCase
{
    use TestHelperTrait;

    private CommandTester $tester;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->tester = new CommandTester(new Application($kernel)->find('app:link-threat-scan'));
    }

    /**
     * Prepares a link to a suspected URL, left for the next flush.
     *
     * @author Claude
     */
    private function addSuspectedLink(string $slug): Link
    {
        $link = new Link();
        $link->url = sprintf('https://%s/%s?token=secret', HttpClientResponseFactory::SUSPECTED_HOST, $slug);
        $link->slug = $slug;

        $this->entityManager->persist($link);

        return $link;
    }

    /**
     * Prepares a suspected link whose Safe Browsing report the administrator rejected at the date.
     *
     * @author Claude
     */
    private function addClearedLink(string $slug, string $reviewedAt): Link
    {
        $link = $this->addSuspectedLink($slug);
        $report = ReportFactory::review(ReportFactory::create($link, 'Suspected'), ReportStatus::Rejected);
        $report->source = ReportSource::SafeBrowsing;
        $report->suspectedUrl = $link->url;
        $report->reviewedAt = new DateTimeImmutable($reviewedAt);

        $this->entityManager->persist($report);

        return $link;
    }

    public function testExecuteWhileOff(): void
    {
        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('The Google Safe Browsing check is off.', $this->tester->getDisplay());
        self::assertSame([], self::getContainer()->get(HttpClientResponseFactory::class)->requests);
    }

    public function testExecute(): void
    {
        self::changeSafeBrowsing();

        $this->addSafeLinks(499);

        $this->addSuspectedLink('suspected');
        $this->addSuspectedLink('trusted')->trust->grant(TrustSource::Domain);
        $this->addSuspectedLink('disabled')->enabled = false;
        $this->addClearedLink('cleared', '-29 days');
        $this->addClearedLink('cleared-long-ago', '-31 days');
        $this->addClearedLink('cleared-then-changed', '-1 day')->url .= '&changed=1';
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();

        $output = $this->tester->getDisplay();

        self::assertStringContainsString("Reported shortcut 'suspected' to suspected.example.com", $output);
        self::assertStringContainsString("Reported shortcut 'trusted'", $output);
        self::assertStringContainsString("Reported shortcut 'cleared-long-ago'", $output);
        self::assertStringContainsString("Reported shortcut 'cleared-then-changed'", $output);
        self::assertStringNotContainsString('token=', $output);
        self::assertStringContainsString('[OK] Checked 506 link(s): 4 reported.', $output);
        self::assertCount(2, self::getContainer()->get(HttpClientResponseFactory::class)->requests);

        $link = $this->entityManager->getRepository(Link::class)->findOneBy(['slug' => 'suspected']);
        $report = $this->entityManager->getRepository(Report::class)->findOneBy(['link' => $link]);

        self::assertTrue($link->enabled);
        self::assertTrue($link->moderation->reported);
        self::assertSame(ReportStatus::Pending, $report->status);
        self::assertSame(ReportSource::SafeBrowsing, $report->source);
        self::assertSame($link->url, $report->suspectedUrl);

        $trustedLink = $this->entityManager->getRepository(Link::class)->findOneBy(['slug' => 'trusted']);

        self::assertFalse($trustedLink->trust->granted);
        self::assertNull($trustedLink->trust->source);
        self::assertTrue($trustedLink->isUnderReview());
        self::assertSame('Google Safe Browsing suspects the target address: phishing.', $report->reason);

        $this->tester->execute([]);

        self::assertStringContainsString('[OK] Checked 502 link(s): 0 reported.', $this->tester->getDisplay());
    }

    /**
     * Prepares safe links, in the order of their identifiers.
     *
     * @author Claude
     */
    private function addSafeLinks(int $count): void
    {
        for ($index = 0; $index < $count; $index++) {
            $link = new Link();
            $link->url = 'https://www.example.com/' . $index;
            $link->slug = 'safe-' . $index;

            $this->entityManager->persist($link);
        }
    }

    public function testExecuteWithEmptyLastBatch(): void
    {
        self::changeSafeBrowsing();

        $this->addSafeLinks(497);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('[OK] Checked 500 link(s): 0 reported.', $this->tester->getDisplay());
        self::assertCount(1, self::getContainer()->get(HttpClientResponseFactory::class)->requests);
    }

    public function testExecuteAfterRefusedBatch(): void
    {
        self::changeSafeBrowsing();
        self::getContainer()->get(HttpClientResponseFactory::class)->refusedUrl = 'https://www.example.com/0';

        $this->addSafeLinks(500);
        $this->addSuspectedLink('suspected');
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame(Command::FAILURE, $this->tester->execute([]));

        $output = $this->tester->getDisplay();

        self::assertStringContainsString("Reported shortcut 'suspected'", $output);
        self::assertStringContainsString('gave no answer for 500 link(s).', $output);
    }

    public function testExecuteWithoutAnswer(): void
    {
        self::changeSafeBrowsing();
        self::getContainer()->get(HttpClientResponseFactory::class)->safeBrowsingStatus = 429;

        $this->addSafeLinks(1500);
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertSame(Command::FAILURE, $this->tester->execute([]));
        self::assertStringContainsString('gave no answer for 1500 link(s).', $this->tester->getDisplay());
        self::assertCount(3, self::getContainer()->get(HttpClientResponseFactory::class)->requests);
    }

    public function testReportCountsAsAnyOther(): void
    {
        self::changeSafeBrowsing();
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->reports->lockOnThreat = false;
        });

        $this->addSuspectedLink('suspected');
        $this->entityManager->flush();
        $this->entityManager->clear();
        $this->tester->execute([]);

        $link = $this->entityManager->getRepository(Link::class)->findOneBy(['slug' => 'suspected']);

        self::assertFalse($link->moderation->reported);
        self::assertSame(1, $this->entityManager->getRepository(Report::class)->count(['link' => $link]));
    }
}
