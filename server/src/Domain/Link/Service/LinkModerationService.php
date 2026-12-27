<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Enum\TrustSource;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Port\LinkEventPublisher;

/**
 * Disables, enables, trusts and deletes a link on behalf of the administrator, outside the review of a report:
 *  an abuse reported by email or by a hosting provider. Reserved to the server console (see LinkCommand).
 * Unlike the owner, the administrator acts on a disabled or reported link. A change sends `link.updated`
 *  with the changed field, as an update by the owner does, `link.trusted` when the link becomes trusted,
 *  and a deletion `link.deleted` with the `admin` reason.
 */
final readonly class LinkModerationService
{
    public function __construct(
        private LinkRepository $repository,
        private LinkEventPublisher $publisher
    ) {
    }

    /**
     * Saves the change of a field and sends its events.
     */
    private function saveChange(Link $link, string $field): void
    {
        $link->updatedAt = new DateTimeImmutable();

        $this->repository->save($link);
        $this->publisher->notify(LinkEvent::Updated, $link, ['fields' => [$field]]);
    }

    /**
     * Enables or disables the link: a disabled link redirects no one, and its owner can neither manage it nor enable it
     *  again. A link its owner disabled already sends no event.
     *
     * @return bool Whether the link changed: false when it was already in that state.
     */
    public function setEnabled(Link $link, bool $enabled): bool
    {
        $wasEnabled = $link->enabled;

        if (!$link->setEnabled($enabled, true)) {
            return false;
        }

        if ($link->enabled === $wasEnabled) {
            $this->repository->save($link);
        } else {
            $this->saveChange($link, 'enabled');
        }

        return true;
    }

    /**
     * Marks the link as trusted, so it skips the warning page, or withdraws that trust.
     *
     * @return bool Whether the link changed: false when it was already in that state.
     */
    public function setTrusted(Link $link, bool $trusted): bool
    {
        if ($link->trust->granted === $trusted) {
            return false;
        }

        if ($trusted) {
            $link->trust->grant(TrustSource::Administrator);
        } else {
            $link->trust->withdraw();
        }

        $this->saveChange($link, 'trusted');

        if ($trusted) {
            $this->publisher->notify(LinkEvent::Trusted, $link);
        }

        return true;
    }

    /**
     * Deletes the link with its reports, and its API key when it manages no other link, whatever its state.
     */
    public function deleteLink(Link $link): void
    {
        $this->publisher->notify(LinkEvent::Deleted, $link, ['reason' => 'admin']);
        $this->repository->remove($link);
    }
}
