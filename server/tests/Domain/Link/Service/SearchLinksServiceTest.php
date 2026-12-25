<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Service;

use App\Domain\Shared\Page;
use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkState;
use App\Domain\Link\Port\LinkSearch;
use App\Domain\Link\Service\SearchLinksService;

/**
 * Tests of SearchLinksService.
 *
 * @author Claude
 */
final class SearchLinksServiceTest extends TestCase
{
    public function testCountsOnlyWhenThePageCannotTellTheTotal(): void
    {
        $partial = $this->createMock(LinkSearch::class);
        $partial->method('search')->willReturn([new Link(), new Link()]);
        $partial->expects($this->never())->method('countMatches');

        self::assertSame(2, new SearchLinksService($partial)->search('docs', '', 1)->total);

        $full = $this->createMock(LinkSearch::class);
        $full->method('search')->willReturn(array_fill(0, Page::SIZE, new Link()));
        $full->expects($this->once())->method('countMatches')->with('docs', LinkState::Trusted)->willReturn(45);

        self::assertSame(45, new SearchLinksService($full)->search('docs', 'trusted', 2)->total);
    }
}
