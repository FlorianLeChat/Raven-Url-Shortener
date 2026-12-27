<?php

declare(strict_types=1);

namespace App\Tests\Domain\Report\Factory;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\TrustSource;
use App\Domain\Report\Enum\ReportStatus;
use App\Domain\Report\Factory\ReportFactory;

/**
 * Tests of ReportFactory.
 */
final class ReportFactoryTest extends TestCase
{
    /**
     * Link to report.
     *
     * @author Claude
     */
    private static function createLink(): Link
    {
        $link = new Link();
        $link->url = 'https://www.example.com/reported';

        return $link;
    }

    public function testCreateUserReport(): void
    {
        $report = ReportFactory::create(self::createLink(), 'Spam', 'test@domain.com', 'fr');

        self::assertSame('test@domain.com', $report->email);
        self::assertSame('Spam', $report->reason);
        self::assertSame('https://www.example.com/reported', $report->suspectedUrl);
        self::assertSame('fr', $report->locale);
        self::assertSame(ReportStatus::Pending, $report->status);
        self::assertNotNull($report->createdAt);
        self::assertNull($report->updatedAt);
    }

    public function testReviewAcceptedReportDisablesLink(): void
    {
        $link = self::createLink();
        $report = ReportFactory::review(ReportFactory::create($link, 'Spam'), ReportStatus::Accepted, true);

        self::assertSame(ReportStatus::Accepted, $report->status);
        self::assertNotNull($report->reviewedAt);
        self::assertSame($report->reviewedAt, $report->updatedAt);
        self::assertFalse($link->enabled);
        self::assertTrue($link->moderation->disabledByAdmin);
        self::assertFalse($link->trust->granted);
    }

    public function testReviewRejectedReportCanTrustLink(): void
    {
        $link = self::createLink();
        $report = ReportFactory::review(ReportFactory::create($link, 'Spam'), ReportStatus::Rejected, true);

        self::assertSame(ReportStatus::Rejected, $report->status);
        self::assertTrue($link->enabled);
        self::assertTrue($link->trust->granted);
        self::assertSame(TrustSource::Administrator, $link->trust->source);
    }
}
