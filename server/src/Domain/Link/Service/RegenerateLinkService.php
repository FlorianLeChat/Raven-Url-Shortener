<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use Exception;
use DateTimeImmutable;
use Random\RandomException;
use App\Domain\Shared\Caller;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Factory\LinkFactory;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\Exception\LinkApiKeyMissing;

/**
 * Replaces the slug, the UUID or the API key of a link with a random one on behalf of its owner, then sends
 *  `link.updated` with the field replaced. A disabled or reported link cannot be regenerated.
 */
final readonly class RegenerateLinkService
{
    public function __construct(
        private LinkFactory $factory,
        private LinkRepository $repository,
        private LinkAccessGuard $accessGuard,
        private SlugGenerator $slugGenerator,
        private SlugAvailability $slugAvailability,
        private ManagementKeys $managementKeys,
        private LinkCreationAccess $creationAccess,
        private LinkEventPublisher $publisher
    ) {
    }

    /**
     * Gives the link a new random slug once its API key is checked: the former short URL stops working. It counts as a
     *  new link (see SlugAvailability::takeForRegeneration()).
     * @throws Exception
     */
    public function regenerateSlug(Caller $caller, Link $link): Link
    {
        $this->accessGuard->checkEditing($caller, $link);

        $slug = $this->slugGenerator->generate();
        $this->slugAvailability->takeForRegeneration($caller, $slug);

        $this->factory->patch($link, 'slug', $slug);

        $this->repository->save($link);
        $this->publisher->notify(LinkEvent::Updated, $link, ['fields' => ['slug']]);

        return $link;
    }

    /**
     * Gives the link a new random UUID v7 once its API key is checked: the short URL under the former UUID stops
     *  working, while the slug, the options, the API key and the reports stay on the link. It counts against the
     *  client, as a new slug does.
     * @throws Exception
     *
     * @author Claude
     */
    public function regenerateId(Caller $caller, Link $link): Link
    {
        $this->accessGuard->checkEditing($caller, $link);

        $this->creationAccess->consume($caller);

        $link->updatedAt = new DateTimeImmutable();

        $this->repository->save($link);
        $link = $this->repository->replaceId($link, Uuid::v7());

        $this->publisher->notify(LinkEvent::Updated, $link, ['fields' => ['id']]);

        return $link;
    }

    /**
     * Replaces the API key of the link once the current one is checked, and extends its validity (see ManagementKeys):
     *  the former key is refused from then on, and the new one is returned once. A key expired for less than its
     *  grace period can still be rotated (see LinkAccessGuard::checkRotation()). The webhook and the MQTT broker
     *  stay on the key, and the new key manages every link the former one did. `link.updated` warns the owner, whose
     *  key someone else may have used. It counts against the client but is never refused for it.
     * @throws LinkApiKeyMissing When an administrator rotates the key of a link without API key.
     * @throws RandomException
     */
    public function rotateApiKey(Caller $caller, Link $link): Link
    {
        $this->accessGuard->checkRotation($caller, $link);

        if ($link->apiKey === null) {
            throw new LinkApiKeyMissing();
        }

        $this->managementKeys->rotate($link->apiKey);

        $this->repository->save($link);
        $this->creationAccess->record($caller);
        $this->publisher->notify(LinkEvent::Updated, $link, ['fields' => ['options.apiKey']]);

        return $link;
    }
}
