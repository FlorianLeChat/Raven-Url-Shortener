<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Shared\Page;
use Random\RandomException;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Port\ApiKeyRepository;
use App\Domain\Link\Exception\ApiKeyExpired;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\Exception\ApiKeyRequired;
use App\Domain\Link\Exception\LinkApiKeyMissing;
use App\Domain\Link\Exception\ManagementKeyFull;
use App\Domain\Link\Exception\LinkAlreadyAttached;
use App\Domain\Link\Exception\ManagementKeyNotShared;

/**
 * Lists the links sharing the management key of a link, and moves a link from one key to another: to an existing key,
 *  which the caller must hold as well as the current one, or to a new key of its own.
 *  Each move sends `link.updated` with `options.apiKey` to the destinations of the key the link leaves, so its owner
 *  learns of a move they did not ask for. A disabled or reported link cannot be moved, and an expired key moves none.
 *
 * @author Claude
 */
final readonly class LinkKeyService
{
    public function __construct(
        private LinkRepository $links,
        private ApiKeyRepository $apiKeys,
        private ManagementKeys $managementKeys,
        private LinkAccessGuard $accessGuard,
        private LinkEventPublisher $publisher
    ) {
    }

    /**
     * Answers a page of the links managed by the key of this one, itself included, the most recent first, disabled
     *  and reported links among them.
     * @throws LinkApiKeyMissing When an administrator reads the key of a link without API key.
     * @throws ValidationFailed When the page is below 1 or above Page::MAX_NUMBER.
     *
     * @return Page<Link>
     *
     * @author Claude
     */
    public function listLinks(Caller $caller, Link $link, int $page): Page
    {
        $this->accessGuard->checkReading($caller, $link);

        return $this->findPage($link->apiKey ?? throw new LinkApiKeyMissing(), $page);
    }

    /**
     * Answers a page of the links managed by the key the caller presents, who names none of them (see listLinks()).
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired When the key is refused (see ManagementKeys).
     * @throws ValidationFailed When the page is below 1 or above Page::MAX_NUMBER.
     *
     * @return Page<Link>
     *
     * @author Claude
     */
    public function listPresentedLinks(Caller $caller, int $page): Page
    {
        return $this->findPage($this->managementKeys->requirePresented($caller), $page);
    }

    /**
     * Reads a page of the links of the key.
     * @throws ValidationFailed When the page is below 1 or above Page::MAX_NUMBER.
     *
     * @return Page<Link>
     *
     * @author Claude
     */
    private function findPage(LinkApiKey $apiKey, int $page): Page
    {
        $links = $this->apiKeys->findLinks($apiKey, Page::getOffset($page), Page::SIZE);

        return new Page($links, $this->apiKeys->countLinks($apiKey), $page);
    }

    /**
     * Refuses a link another request moved off its key since it was read.
     * @throws InvalidApiKey
     *
     * @author Claude
     */
    private function ensureStillManaged(?LinkApiKey $apiKey, Link $link): void
    {
        if ($apiKey !== null && !$this->apiKeys->isManaging($apiKey, $link)) {
            throw new InvalidApiKey();
        }
    }

    /**
     * Gives the link its new key, and warns the destinations of the key it leaves.
     *
     * @author Claude
     */
    private function move(Link $link, LinkApiKey $target): void
    {
        $link->updatedAt = new DateTimeImmutable();

        $this->publisher->notify(LinkEvent::Updated, $link, ['fields' => ['options.apiKey']]);

        $link->apiKey = $target;
        $this->links->save($link);
    }

    /**
     * Moves the link to the key of this clear value, once both keys are checked. The link then follows the webhook,
     *  the MQTT broker, the reminder address and the expiration date of that key. The key it leaves is deleted
     *  when it managed no other link. An administrator moves any link, one without API key included, but presents the
     *  target key all the same.
     * @throws ValidationFailed When the target key is malformed, unknown or expired.
     * @throws LinkAlreadyAttached When the link is on that key already.
     * @throws ManagementKeyFull When the target key is at the cap.
     *
     * @author Claude
     */
    public function attach(Caller $caller, Link $link, string $plainKey): Link
    {
        $this->accessGuard->checkManagement($caller, $link);

        $former = $link->apiKey;
        $target = $this->managementKeys->findTarget($plainKey);

        if ($former !== null && $former->id->equals($target->id)) {
            throw new LinkAlreadyAttached();
        }

        $held = array_values(array_filter([$former, $target]));

        $this->apiKeys->lock($held, function () use ($link, $former, $target): void {
            $this->ensureStillManaged($former, $link);
            $this->managementKeys->ensureCapacity($target);
            $this->move($link, $target);
            $this->apiKeys->removeEmptied(array_filter([$former]));
        });

        return $link;
    }

    /**
     * Gives the link a new key of its own, whose clear value is on the returned link, once (see
     *  ManagementKeys::issue()). The webhook, the MQTT broker and the reminder address stay with the shared key: the
     *  new one starts without any.
     * @throws LinkApiKeyMissing When an administrator detaches a link without API key.
     * @throws ManagementKeyNotShared When the key manages no other link.
     * @throws RandomException
     *
     * @author Claude
     */
    public function detach(Caller $caller, Link $link): Link
    {
        $this->accessGuard->checkManagement($caller, $link);

        $former = $link->apiKey ?? throw new LinkApiKeyMissing();

        $this->apiKeys->lock([$former], function () use ($link, $former): void {
            $this->ensureStillManaged($former, $link);

            if ($this->apiKeys->countLinks($former) === 1) {
                throw new ManagementKeyNotShared();
            }

            $this->move($link, $this->managementKeys->issue());
        });

        return $link;
    }
}
