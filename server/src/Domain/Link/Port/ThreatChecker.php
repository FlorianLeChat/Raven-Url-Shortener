<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use SensitiveParameter;
use App\Domain\Link\Enum\ThreatType;
use App\Domain\Link\Exception\ThreatCheckUnavailable;

/**
 * Asks a threat intelligence service which target URLs it suspects.
 *
 * @author Claude
 */
interface ThreatChecker
{
    /**
     * Most URLs a single call accepts.
     *
     * @author Claude
     */
    public const int MAX_URLS = 500;

    /**
     * Checks up to MAX_URLS URLs in a single request.
     *
     * @param list<string> $urls
     * @return array<string, list<ThreatType>> Threats of each suspected URL, keyed by the URL; the others are left out.
     * @throws ThreatCheckUnavailable When the service gives no answer.
     *
     * @author Claude
     */
    public function findThreats(#[SensitiveParameter] string $apiKey, array $urls): array;

    /**
     * Tries a key. A service that does not answer refuses nothing: only a clear refusal of the key counts.
     *
     * @author Claude
     */
    public function acceptsKey(#[SensitiveParameter] string $apiKey): bool;
}
