<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Link\Enum\ThreatType;
use App\Domain\Link\Port\ThreatChecker;
use App\Domain\Link\Exception\UnsafeUrl;
use App\Domain\Link\Port\ThreatCheckCircuit;
use App\Domain\Link\Port\ThreatCheckLimiter;
use App\Domain\Link\Exception\TooManyThreatChecks;
use App\Domain\Link\Exception\ThreatCheckUnavailable;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Looks for the target URLs Google Safe Browsing suspects, when the administrator turned the check on (see
 *  SafeBrowsingSettings).
 *
 * @author Claude
 */
final readonly class ThreatCheck
{
    public function __construct(
        private ThreatChecker $threatChecker,
        private ThreatCheckCircuit $circuit,
        private ThreatCheckLimiter $limiter,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Tells whether the check is on and holds its key.
     *
     * @author Claude
     */
    public function isEnabled(): bool
    {
        $settings = $this->instanceSettings->getSettings()->links->safeBrowsing;

        return $settings->enabled && $settings->apiKey !== null;
    }

    /**
     * Finds the suspected URLs among those given, none while the check is off.
     *
     * @param list<string> $urls ThreatChecker::MAX_URLS at most.
     * @return array<string, list<ThreatType>> Threats of each suspected URL, keyed by the URL.
     * @throws ThreatCheckUnavailable
     *
     * @author Claude
     */
    public function findThreats(array $urls): array
    {
        $apiKey = $this->instanceSettings->getSettings()->links->safeBrowsing->apiKey;

        if ($apiKey === null || $urls === [] || !$this->isEnabled()) {
            return [];
        }

        return $this->threatChecker->findThreats($apiKey, $urls);
    }

    /**
     * Finds the threats of the target URL of a link being saved, at once without an answer while the checks are paused.
     *  Only a check sent to the service counts against the client. A request the service refused does not count as an
     *  outage: a single odd URL would otherwise pause the checks of everyone.
     *
     * @param list<string> $urls
     * @return array<string, list<ThreatType>>
     * @throws TooManyThreatChecks
     * @throws ThreatCheckUnavailable
     *
     * @author Claude
     */
    private function findThreatsUnlessPaused(array $urls): array
    {
        if ($this->circuit->isPaused()) {
            throw new ThreatCheckUnavailable();
        }

        $this->limiter->consume();

        try {
            $threats = $this->findThreats($urls);
        } catch (ThreatCheckUnavailable $exception) {
            if ($exception->isOutage) {
                $this->circuit->recordOutage();
            }

            throw $exception;
        }

        $this->circuit->recordAnswer();

        return $threats;
    }

    /**
     * Refuses a suspected target URL, or one that redirects to a suspected URL. A URL that could not be
     *  checked is refused too, unless the administrator chose to accept it. Does nothing while the check is off.
     *
     * @param string $finalUrl URL the target URL leads to, the same without a redirection (see UrlChecker).
     * @throws UnsafeUrl
     * @throws TooManyThreatChecks When the client has used its checks of the day.
     * @throws ThreatCheckUnavailable
     *
     * @author Claude
     */
    public function ensureSafe(string $url, string $finalUrl): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        try {
            $threats = $this->findThreatsUnlessPaused([$url, $finalUrl]);
        } catch (ThreatCheckUnavailable $exception) {
            if ($this->instanceSettings->getSettings()->links->safeBrowsing->blockWhenUnavailable) {
                throw $exception;
            }

            return;
        }

        $found = array_merge(...array_values($threats));

        if ($found !== []) {
            throw new UnsafeUrl($url, $found[0]);
        }
    }
}
