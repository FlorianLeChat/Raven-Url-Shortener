<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeImmutable;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\ValueObject\ManagedLink;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Exception\ApiKeyRequired;
use App\Domain\Trust\Port\TrustRequestRepository;
use App\Domain\Link\Exception\LinkDisabledByAdmin;

/**
 * Reads a link for its management and lets its owner switch it off and on, through its API key.
 *  Like the deletion, both accept a disabled link, and the reading a reported one too
 *  (see LinkAccessGuard::checkReading() and LinkAccessGuard::checkOwnership()).
 *
 * @author Claude
 */
final readonly class ManageLinkService
{
    public function __construct(
        private LinkAccessGuard $accessGuard,
        private LinkRepository $repository,
        private TrustRequestRepository $trustRequests,
        private LinkEventPublisher $publisher
    ) {
    }

    /**
     * Answers the link and its latest trust request once its API key is checked, without counting a visit nor
     *  sending `link.visited`: the owner reads their link, nobody visits it.
     * A link waiting for the review of a report is answered too, with `reported`.
     * @throws ApiKeyRequired|InvalidApiKey
     *
     * @author Claude
     */
    public function getLink(Caller $caller, Link $link): ManagedLink
    {
        $this->accessGuard->checkReading($caller, $link);

        return new ManagedLink($link, $this->trustRequests->findLatest($link));
    }

    /**
     * Enables or disables the link once its API key is checked, then sends `link.updated` with `enabled`.
     *  A disabled link redirects no one until its owner enables it again. Asking for the current state changes
     *  nothing and sends no event. Only an administrator enables again a link one of them disabled (see
     *  LinkModeration::$disabledByAdmin); disabling one its owner disabled already sends no event either.
     * @throws ApiKeyRequired|InvalidApiKey
     * @throws LinkReported When a report of the link still waits for an administrator.
     * @throws LinkDisabledByAdmin When the owner enables a link an administrator disabled.
     *
     * @author Claude
     */
    public function setEnabled(Caller $caller, Link $link, bool $enabled): Link
    {
        $this->accessGuard->checkOwnership($caller, $link);

        if ($enabled && !$caller->isAdmin && $link->moderation->disabledByAdmin) {
            throw new LinkDisabledByAdmin();
        }

        $wasEnabled = $link->enabled;

        if (!$link->setEnabled($enabled, $caller->isAdmin)) {
            return $link;
        }

        $link->updatedAt = new DateTimeImmutable();

        $this->repository->save($link);

        if ($link->enabled !== $wasEnabled) {
            $this->publisher->notify(LinkEvent::Updated, $link, ['fields' => ['enabled']]);
        }

        return $link;
    }
}
