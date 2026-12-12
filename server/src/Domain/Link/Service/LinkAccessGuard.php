<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\ApiKeyAudit;
use App\Domain\Link\Exception\LinkDisabled;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Exception\ApiKeyRequired;

/**
 * Decides whether a caller may manage a link (update, delete, test its destinations): the caller presents
 *  the API key of the link, and the link is neither disabled nor locked by a pending report. Reading a link
 *  for its management and switching it on or off accept a disabled link (see checkOwnership()).
 */
final readonly class LinkAccessGuard
{
    public function __construct(
        private ApiKeyAudit $apiKeyAudit
    ) {
    }

    /**
     * Compares the hash of the API key the caller presents (`Bearer <key>`) with the stored hash of the API key
     *  of the link, in constant time. A link without an API key refuses every key.
     * An administrator manages any link without its key. The outcome is recorded for the logs (see ApiKeyAudit).
     * @throws ApiKeyRequired When the caller presents no key.
     * @throws InvalidApiKey When the key is malformed or does not match.
     */
    private function checkApiKey(Caller $caller, Link $link): void
    {
        if ($caller->isAdmin) {
            return;
        }

        if (!$caller->hasCredential()) {
            $this->apiKeyAudit->record(false);

            throw new ApiKeyRequired();
        }

        $headerApiKey = $caller->getApiKey();
        $storedApiKey = $link->apiKey->key ?? '';
        $isMatchingKey = hash_equals($storedApiKey, SecretKey::hash($headerApiKey));
        $isValidApiKey = SecretKey::isWellFormed($headerApiKey) && $isMatchingKey;

        $this->apiKeyAudit->record($isValidApiKey);

        if (!$isValidApiKey) {
            throw new InvalidApiKey();
        }
    }

    /**
     * Checks the API key first, so a caller without it learns nothing about the state of the link.
     * @throws ApiKeyRequired|InvalidApiKey
     * @throws LinkDisabled When the link has been disabled.
     * @throws LinkReported When a report of the link still waits for an administrator.
     */
    public function checkManagement(Caller $caller, Link $link): void
    {
        $this->checkApiKey($caller, $link);

        if (!$link->enabled) {
            throw new LinkDisabled();
        }

        if ($link->reported) {
            throw new LinkReported();
        }
    }

    /**
     * Checks the API key and the pending reports, but accepts a disabled link, so its owner can read it
     *  and enable it again (see ManageLinkService).
     * @throws ApiKeyRequired|InvalidApiKey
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
