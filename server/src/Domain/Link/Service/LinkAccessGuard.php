<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Port\ApiKeyAudit;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Exception\LinkDisabled;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Exception\ApiKeyExpired;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Exception\ApiKeyRequired;

/**
 * Decides whether a caller may manage a link (update, delete, test its destinations): the caller presents
 *  the API key of the link, which other links may share, still valid, and the link is neither disabled nor locked by
 *  a pending report.
 *  Reading a link for its management accepts a disabled or reported link (see checkReading()), and switching it
 *  on or off, or deleting it, a disabled one (see checkOwnership()).
 *  An expired key only rotates itself, during its grace period (see checkRotation() and
 *  LinkApiKey::GRACE_PERIOD_DAYS).
 */
final readonly class LinkAccessGuard
{
    public function __construct(
        private ApiKeyAudit $apiKeyAudit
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

        self::checkExpiration($apiKey, $isRotation);
    }

    /**
     * Refuses an expired key, except for its rotation before the end of its grace period.
     * @throws ApiKeyExpired With the rotation deadline while the grace period runs, without one past it.
     *
     * @author Claude
     */
    public static function checkExpiration(LinkApiKey $apiKey, bool $isRotation = false): void
    {
        if (!$apiKey->isExpired()) {
            return;
        }

        $deadline = $apiKey->getRotationDeadline();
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
     * @throws LinkReported When a report of the link still waits for an administrator.
     *
     * @author Claude
     */
    public static function checkState(Link $link): void
    {
        if (!$link->enabled) {
            throw new LinkDisabled();
        }

        if ($link->reported) {
            throw new LinkReported();
        }
    }

    /**
     * Checks the API key first, so a caller without it learns nothing about the state of the link.
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired
     * @throws LinkDisabled When the link has been disabled.
     * @throws LinkReported When a report of the link still waits for an administrator.
     */
    public function checkManagement(Caller $caller, Link $link): void
    {
        $this->checkApiKey($caller, $link);

        self::checkState($link);
    }

    /**
     * Checks the API key and the state of the link as checkManagement() does, but accepts a key expired
     *  for less than its grace period, so its owner can replace it (see RegenerateLinkService::rotateApiKey()).
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired|LinkDisabled|LinkReported
     *
     * @author Claude
     */
    public function checkRotation(Caller $caller, Link $link): void
    {
        $this->checkApiKey($caller, $link, true);

        self::checkState($link);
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
     * @throws LinkReported When a report of the link still waits for an administrator.
     */
    public function checkOwnership(Caller $caller, Link $link): void
    {
        $this->checkApiKey($caller, $link);

        if ($link->reported) {
            throw new LinkReported();
        }
    }
}
