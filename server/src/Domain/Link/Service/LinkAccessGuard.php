<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateInterval;
use DateTimeImmutable;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Port\ApiKeyAudit;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Exception\LinkFrozen;
use App\Domain\Link\Exception\LinkDisabled;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Exception\ApiKeyExpired;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Report\Port\ReportRepository;
use App\Domain\Link\Exception\ApiKeyRequired;
use App\Domain\Trust\Exception\LinkAwaitingTrust;
use App\Domain\Trust\Port\TrustRequestRepository;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Decides whether a caller may manage a link (update, delete, test its destinations): the caller presents
 *  the API key of the link, which other links may share, still valid, and the link is neither disabled nor locked by
 *  enough pending reports, which lock no trusted link (see Link::isUnderReview()). A single pending report stops the
 *  changes and the actions of its owner, when the administrator set it so (see checkFreeze()).
 *  Changing its fields also waits for the review of its trust request (see checkEditing()).
 *  Reading a link for its management accepts a disabled or reported link (see checkReading()), and switching it
 *  on or off, or deleting it, a disabled one (see checkOwnership()).
 *  An expired key only rotates itself, during its grace period (see checkRotation() and ManagementKeySettings).
 */
final readonly class LinkAccessGuard
{
    public function __construct(
        private ApiKeyAudit $apiKeyAudit,
        private ReportRepository $reports,
        private TrustRequestRepository $trustRequests,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Compares the hash of the API key the caller presents (`Bearer <key>`) with the stored hash of the API key
     *  of the link, in constant time, then checks its expiration. A link without an API key refuses every key.
     * An administrator manages any link without its key. The outcome of the comparison is recorded for the logs
     *  (see ApiKeyAudit): an expired key is the right one, refused for its date.
     * @param bool $isRotation Whether the caller rotates the key, which an expired key may do during its grace period.
     * @throws ApiKeyRequired When the caller presents no key.
     * @throws InvalidApiKey When the key is malformed or does not match.
     * @throws ApiKeyExpired When the key has expired, outside a rotation during its grace period.
     */
    private function checkApiKey(Caller $caller, Link $link, bool $isRotation = false): void
    {
        if ($caller->isAdmin) {
            return;
        }

        if (!$caller->hasCredential()) {
            $this->apiKeyAudit->record(false);

            throw new ApiKeyRequired();
        }

        $apiKey = $link->apiKey;
        $headerApiKey = $caller->getApiKey();
        $isMatchingKey = hash_equals($apiKey->key ?? '', SecretKey::hash($headerApiKey));
        $isValidApiKey = SecretKey::isWellFormed($headerApiKey) && $isMatchingKey;

        $this->apiKeyAudit->record($isValidApiKey);

        if ($apiKey === null || !$isValidApiKey) {
            throw new InvalidApiKey();
        }

        $gracePeriod = $this->instanceSettings->getSettings()->links->managementKeys->getGracePeriod();

        self::checkExpiration($apiKey, $gracePeriod, $isRotation);
    }

    /**
     * Refuses an expired key, except for its rotation before the end of its grace period.
     * @param DateInterval $gracePeriod Length of that period (see ManagementKeySettings).
     * @throws ApiKeyExpired With the rotation deadline while the grace period runs, without one past it.
     *
     * @author Claude
     */
    public static function checkExpiration(LinkApiKey $apiKey, DateInterval $gracePeriod, bool $isRotation = false): void
    {
        if (!$apiKey->isExpired()) {
            return;
        }

        $deadline = $apiKey->getRotationDeadline($gracePeriod);
        $isRotatable = $deadline > new DateTimeImmutable();

        if ($isRotation && $isRotatable) {
            return;
        }

        throw new ApiKeyExpired($isRotatable ? $deadline : null);
    }

    /**
     * Refuses a link nobody but the administrator may read or manage: disabled, or reported and waiting for its
     *  review. A visit calls it too (see GetLinkDetailsService), so the API enforces moderation, not only its client.
     * @throws LinkDisabled When the link has been disabled.
     * @throws LinkReported When the reports of the link, not trusted, lock it until their review.
     *
     * @author Claude
     */
    public static function checkState(Link $link): void
    {
        if (!$link->enabled) {
            throw new LinkDisabled();
        }

        if ($link->isUnderReview()) {
            throw new LinkReported();
        }
    }

    /**
     * Refuses any change or action of the owner while a report of the link waits for its review, trusted link included:
     *  they could otherwise clean the page the administrator is about to read, or delete the report with the link. The
     *  administrator is exempt, and can turn the rule off (see ReportSettings::$freezeLinks).
     * @throws LinkFrozen
     *
     * @author Claude
     */
    private function checkFreeze(Caller $caller, Link $link): void
    {
        $isFreezing = !$caller->isAdmin && $this->instanceSettings->getSettings()->links->reports->freezeLinks;

        if ($isFreezing && $this->reports->countPending($link) > 0) {
            throw new LinkFrozen();
        }
    }

    /**
     * Checks the API key first, so a caller without it learns nothing about the state of the link.
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired
     * @throws LinkDisabled When the link has been disabled.
     * @throws LinkReported When the reports of the link, not trusted, lock it until their review.
     * @throws LinkFrozen When a report of the link waits for its review.
     */
    public function checkManagement(Caller $caller, Link $link): void
    {
        $this->checkApiKey($caller, $link);

        self::checkState($link);
        $this->checkFreeze($caller, $link);
    }

    /**
     * Checks the API key and the state of the link as checkManagement() does, then refuses to change a link whose trust
     *  request waits for its review: its owner could otherwise replace the address the administrator read right before
     *  they accept it. The administrator changes it anyway.
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired|LinkDisabled|LinkReported|LinkFrozen
     * @throws LinkAwaitingTrust When a trust request of the link is pending.
     *
     * @author Claude
     */
    public function checkEditing(Caller $caller, Link $link): void
    {
        $this->checkManagement($caller, $link);

        if (!$caller->isAdmin && $this->trustRequests->hasPending($link)) {
            throw new LinkAwaitingTrust();
        }
    }

    /**
     * Checks the API key and the state of the link as checkManagement() does, but accepts a key expired
     *  for less than its grace period, so its owner can replace it (see RegenerateLinkService::rotateApiKey()).
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired|LinkDisabled|LinkReported|LinkFrozen
     *
     * @author Claude
     */
    public function checkRotation(Caller $caller, Link $link): void
    {
        $this->checkApiKey($caller, $link, true);

        self::checkState($link);
        $this->checkFreeze($caller, $link);
    }

    /**
     * Checks the API key alone, so its owner reads a disabled link, and a reported one while it waits for its review:
     *  a report, which anyone can file, then blocks the changes of the link but never hides it from its owner
     *  (see ManageLinkService::getLink() and StatisticsService::getLinkStatistics()).
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired
     *
     * @author Claude
     */
    public function checkReading(Caller $caller, Link $link): void
    {
        $this->checkApiKey($caller, $link);
    }

    /**
     * Checks the API key and the pending reports, but accepts a disabled link, so its owner can enable it again
     *  or delete it (see ManageLinkService::setEnabled() and DeleteLinkService::deleteLink()).
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired
     * @throws LinkReported When the reports of the link, not trusted, lock it until their review.
     * @throws LinkFrozen When a report of the link waits for its review.
     */
    public function checkOwnership(Caller $caller, Link $link): void
    {
        $this->checkApiKey($caller, $link);

        if ($link->isUnderReview()) {
            throw new LinkReported();
        }

        $this->checkFreeze($caller, $link);
    }
}
