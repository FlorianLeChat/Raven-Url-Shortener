<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\ReservedWords;
use PHPUnit\Framework\Attributes\TestWith;
use App\Domain\Instance\Entity\LinkSettings;

/**
 * Tests of ReservedWords on the words of a new instance.
 *
 * @author Claude
 */
final class ReservedWordsTest extends TestCase
{
    #[TestWith(['pay-pal', 'paypal'])]
    #[TestWith(['paypaI', 'paypal'])]
    #[TestWith(['p4yp4l-page', 'paypal'])]
    #[TestWith(['my-arnazon-order', 'amazon'])]
    #[TestWith(['g00gle', 'google'])]
    #[TestWith(['appleid', 'apple'])]
    #[TestWith(['MonDHL', 'dhl'])]
    #[TestWith(['cpamservice', 'cpam'])]
    public function testFind(string $slug, string $word): void
    {
        self::assertSame($word, ReservedWords::find($slug, LinkSettings::DEFAULT_RESERVED_SLUGS));
    }

    #[TestWith(['pineapple'])]
    #[TestWith(['revolution'])]
    #[TestWith(['designing'])]
    #[TestWith(['localcloud'])]
    #[TestWith(['service-client'])]
    #[TestWith(['summer-sale-2026'])]
    public function testFindNothing(string $slug): void
    {
        self::assertNull(ReservedWords::find($slug, LinkSettings::DEFAULT_RESERVED_SLUGS));
    }

    public function testShortWordIsNotDisguised(): void
    {
        self::assertSame('ups', ReservedWords::find('my-UPS', ['ups']));
        self::assertNull(ReservedWords::find('level-up5', ['ups']));
        self::assertNull(ReservedWords::find('login', []));
    }

    public function testLongList(): void
    {
        $words = array_map(static fn (int $index): string => str_pad((string) $index, 50, 'a'), range(1, 499));

        self::assertSame('apple', ReservedWords::find('applelogin', [...$words, 'apple', 'login']));
    }
}
