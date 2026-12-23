<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use App\Tests\Mock\UnreachableCachePool;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use App\Infrastructure\Http\CachedThreatCheckCircuit;

/**
 * Tests of CachedThreatCheckCircuit, on a cache in memory.
 *
 * @author Claude
 */
final class CachedThreatCheckCircuitTest extends TestCase
{
    public function testPause(): void
    {
        $cache = new ArrayAdapter();
        $circuit = new CachedThreatCheckCircuit(new NullLogger(), $cache);

        $circuit->recordOutage();
        $circuit->recordOutage();
        $circuit->recordAnswer();
        $circuit->recordOutage();
        $circuit->recordOutage();

        self::assertFalse($circuit->isPaused());

        $circuit->recordOutage();

        self::assertTrue($circuit->isPaused());

        $cache->deleteItem(CachedThreatCheckCircuit::PAUSE_KEY);

        self::assertFalse($circuit->isPaused());

        $circuit->recordOutage();

        self::assertTrue($circuit->isPaused());
    }

    public function testUnreachableCache(): void
    {
        $circuit = new CachedThreatCheckCircuit(new NullLogger(), new UnreachableCachePool());

        for ($index = 0; $index < CachedThreatCheckCircuit::MAX_OUTAGES; $index++) {
            $circuit->recordOutage();
        }

        self::assertFalse($circuit->isPaused());
    }
}
