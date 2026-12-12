<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Port\LinkEventPublisher;

/**
 * Deletes a shortened link on behalf of its owner.
 *
 * @author Florian Trayon
 */
final readonly class DeleteLinkService
{
    public function __construct(
        private LinkAccessGuard $accessGuard,
        private LinkRepository $repository,
        private LinkEventPublisher $publisher
    ) {
    }

    /**
     * Deletes the link once its API key is checked. A disabled or reported link cannot be deleted.
     * `link.deleted` tells whether the owner or an administrator deleted the link.
     *
     * @author Florian Trayon
     */
    public function deleteLink(Caller $caller, Link $link): Link
    {
        $this->accessGuard->checkManagement($caller, $link);

        $this->publisher->notify(LinkEvent::Deleted, $link, ['reason' => $caller->isAdmin ? 'admin' : 'owner']);
        $this->repository->remove($link);

        return $link;
    }
}
