<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use App\Domain\Shared\Caller;
use PHPUnit\Framework\TestCase;
use App\Infrastructure\Security\CaptchaDifficulty;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Tests of CaptchaDifficulty.
 *
 * @author Claude
 */
final class CaptchaDifficultyTest extends TestCase
{
    public function testDifficulty(): void
    {
        $policy = ['id' => 'pace', 'policy' => 'sliding_window', 'limit' => 1_000, 'interval' => '1 hour'];
        $difficulty = new CaptchaDifficulty(new RateLimiterFactory($policy, new InMemoryStorage()));
        $record = static function (Caller $caller, int $links) use ($difficulty): int {
            for ($link = 0; $link < $links; $link++) {
                $difficulty->record($caller);
            }

            return $difficulty->get();
        };

        self::assertSame(1, $record(new Caller(), CaptchaDifficulty::LINKS_PER_STEP - 1));
        self::assertSame(1, $record(new Caller(true), 1));
        self::assertSame(1, $record(new Caller(capabilities: [AccessKeyCapability::ReservedSlugs->value]), 1));
        self::assertSame(2, $record(new Caller(), 1));
        self::assertSame(CaptchaDifficulty::MAXIMUM, $record(new Caller(), CaptchaDifficulty::LINKS_PER_STEP * 6));
    }
}
