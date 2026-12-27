<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Service;

use App\Domain\Shared\Caller;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Service\ManagementKeys;
use App\Domain\Link\Exception\ApiKeyExpired;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Exception\ApiKeyRequired;
use App\Domain\Statistics\ValueObject\Period;
use App\Domain\Statistics\ValueObject\LinkRanking;
use App\Domain\Statistics\Port\VisitCountRepository;

/**
 * Compares the visits of the links sharing a management key, for the holder of that key.
 *
 * @author Claude
 */
final readonly class LinkRankingService
{
    /**
     * Links a ranking lists, the most visited first.
     *
     * @author Claude
     */
    public const int MAX_LINKS = 100;

    public function __construct(
        private ManagementKeys $managementKeys,
        private VisitCountRepository $visits
    ) {
    }

    /**
     * Ranks the links of the key the caller presents by their visits over the last days, those without a visit left
     *  out. Disabled and reported links are ranked too, since their owner reads their statistics.
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired When the key is refused (see ManagementKeys).
     * @throws ValidationFailed When the number of days is not a length of Period.
     *
     * @author Claude
     */
    public function rankLinks(Caller $caller, int $days): LinkRanking
    {
        $apiKey = $this->managementKeys->requirePresented($caller);
        $period = new Period($days);

        return new LinkRanking($period, $this->visits->findTopLinks($period, self::MAX_LINKS, $apiKey));
    }
}
