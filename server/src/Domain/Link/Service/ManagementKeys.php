<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use Random\RandomException;
use App\Domain\Shared\Caller;
use App\Domain\Shared\Message;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Port\ApiKeyAudit;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Port\ApiKeyRepository;
use App\Domain\Link\Exception\ApiKeyExpired;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Exception\ApiKeyRequired;
use App\Domain\Link\Factory\LinkApiKeyFactory;
use App\Domain\Link\Exception\ManagementKeyFull;
use App\Domain\Instance\Entity\ManagementKeySettings;
use App\Domain\Link\ValueObject\ManagementKeyDetails;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Finds the management key a caller presents to put a link on it, and makes sure it has room for one more: a link
 *  created with an existing key (see CreateLinkService) or moved to another one (see LinkKeyService).
 *  It also describes the key to its holder before they create links with it, and issues and rotates the keys with the
 *  validity set by the administrator (see ManagementKeySettings).
 *
 * @author Claude
 */
final readonly class ManagementKeys
{
    public function __construct(
        private ApiKeyAudit $audit,
        private LinkRepository $links,
        private ApiKeyRepository $repository,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Reads the lifetime of the keys set by the administrator.
     *
     * @author Claude
     */
    private function getSettings(): ManagementKeySettings
    {
        return $this->instanceSettings->getSettings()->links->managementKeys;
    }

    /**
     * Finds the key of this clear value, whatever its expiration.
     *
     * @author Claude
     */
    private function find(string $plainKey): ?LinkApiKey
    {
        return SecretKey::isWellFormed($plainKey) ? $this->repository->findByHash(SecretKey::hash($plainKey)) : null;
    }

    /**
     * Finds the key a new link joins, sent as `Authorization: Bearer <key>`, or null when the caller presents none.
     *  The administrator API key, sent in the same header, is no management key. The outcome is recorded for the logs.
     * @throws InvalidApiKey When the key is malformed or unknown.
     * @throws ApiKeyExpired When the key has expired: it only rotates itself.
     *
     * @author Claude
     */
    public function findPresented(Caller $caller): ?LinkApiKey
    {
        if ($caller->isAdmin || !$caller->hasCredential()) {
            return null;
        }

        $apiKey = $this->find($caller->getApiKey());
        $this->audit->record($apiKey !== null);

        if ($apiKey === null) {
            throw new InvalidApiKey();
        }

        LinkAccessGuard::checkExpiration($apiKey, $this->getSettings()->getGracePeriod());

        return $apiKey;
    }

    /**
     * Finds the key the caller presents, for a request about the key itself. The administrator API key is no
     *  management key, so an administrator is asked for one too.
     * @throws ApiKeyRequired When the caller presents no management key.
     * @throws InvalidApiKey When the key is malformed or unknown.
     * @throws ApiKeyExpired When the key has expired.
     *
     * @author Claude
     */
    public function requirePresented(Caller $caller): LinkApiKey
    {
        return $this->findPresented($caller) ?? throw new ApiKeyRequired();
    }

    /**
     * Creates a key for the link it is then set on, whose clear value stays on it for the response.
     * @throws RandomException
     *
     * @author Claude
     */
    public function issue(): LinkApiKey
    {
        return LinkApiKeyFactory::create($this->getSettings()->getValidity());
    }

    /**
     * Gives the key a new value and a new validity, whose clear value stays on it for the response.
     * @throws RandomException
     *
     * @author Claude
     */
    public function rotate(LinkApiKey $apiKey): void
    {
        LinkApiKeyFactory::rotate($apiKey, $this->getSettings()->getValidity());
    }

    /**
     * Describes the key the caller presents, who names none of its links.
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired When the key is refused (see requirePresented()).
     *
     * @author Claude
     */
    public function describe(Caller $caller): ManagementKeyDetails
    {
        $apiKey = $this->requirePresented($caller);
        $latestLink = $this->repository->findLinks($apiKey, 0, 1)[0] ?? null;

        return new ManagementKeyDetails(
            $this->repository->countLinks($apiKey),
            $this->instanceSettings->getSettings()->links->maxLinksPerKey,
            $latestLink?->slug,
            $apiKey->expiresAt
        );
    }

    /**
     * Finds the key a link moves to, sent as the `apiKey` field. A refusal names the field, so it is never taken for
     *  a refusal of the current key of the link, and leaves the value out of the error body.
     * @throws ValidationFailed When the key is malformed, unknown or expired.
     *
     * @author Claude
     */
    public function findTarget(string $plainKey): LinkApiKey
    {
        $apiKey = $this->find($plainKey);

        if ($apiKey === null) {
            throw self::refuseTarget('INVALID_API_KEY_ERROR', 'target_invalid');
        }

        if ($apiKey->isExpired()) {
            throw self::refuseTarget('EXPIRED_API_KEY_ERROR', 'target_expired');
        }

        return $apiKey;
    }

    /**
     * Builds the refusal of the `apiKey` field.
     *
     * @author Claude
     */
    private static function refuseTarget(string $code, string $messageKey): ValidationFailed
    {
        return ValidationFailed::single('apiKey', $code, null, new Message($messageKey, domain: 'api_key'));
    }

    /**
     * Refuses one more link on a key that manages as many as the administrator allows. A key always manages a link:
     *  one without any was emptied and deleted by another request meanwhile.
     * @throws InvalidApiKey When the key was deleted meanwhile.
     * @throws ManagementKeyFull When the key is at the cap.
     *
     * @author Claude
     */
    public function ensureCapacity(LinkApiKey $apiKey): void
    {
        $count = $this->repository->countLinks($apiKey);
        $limit = $this->instanceSettings->getSettings()->links->maxLinksPerKey;

        if ($count === 0) {
            throw new InvalidApiKey();
        }

        if ($count >= $limit) {
            throw new ManagementKeyFull($limit);
        }
    }

    /**
     * Saves a new link, on the existing key it joins when there is one: the cap is checked again while the key is
     *  held, so concurrent creations cannot go past it.
     * @throws InvalidApiKey|ManagementKeyFull
     *
     * @author Claude
     */
    public function saveNewLink(Link $link, ?LinkApiKey $sharedKey): void
    {
        if ($sharedKey === null) {
            $this->links->save($link);

            return;
        }

        $this->repository->lock([$sharedKey], function () use ($link, $sharedKey): void {
            $this->ensureCapacity($sharedKey);
            $this->links->save($link);
        });
    }
}
