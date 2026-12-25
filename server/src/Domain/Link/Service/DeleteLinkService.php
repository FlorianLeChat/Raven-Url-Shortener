<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Exception\LinkFrozen;
use App\Domain\Link\Exception\LinkReported;
use App\Domain\Link\Exception\ApiKeyExpired;
use App\Domain\Link\Exception\InvalidApiKey;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Report\Port\ReportRepository;
use App\Domain\Link\Exception\ApiKeyRequired;
use App\Domain\Link\Exception\LinkDisabledAfterReview;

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
        private ReportRepository $reportRepository,
        private LinkEventPublisher $publisher
    ) {
    }

    /**
     * Deletes the link once its API key is checked, and that key when it manages no other link. The owner
     *  deletes a disabled link without putting it back online first, but neither one with a report waiting for its
     *  review (see LinkAccessGuard::checkFreeze()), nor one an administrator disabled by accepting a report: its slug
     *  would be free for the same link again.
     * `link.deleted` tells whether the owner or an administrator deleted the link.
     * @throws ApiKeyRequired|InvalidApiKey|ApiKeyExpired
     * @throws LinkReported When the reports of the link, not trusted, lock it until their review.
     * @throws LinkFrozen When the owner deletes a link with a report still waiting for an administrator.
     * @throws LinkDisabledAfterReview When the owner deletes a link an administrator disabled after a report.
     *
     * @author Florian Trayon
     */
    public function deleteLink(Caller $caller, Link $link): Link
    {
        $this->accessGuard->checkOwnership($caller, $link);


        if (!$link->enabled && !$caller->isAdmin && $this->reportRepository->hasAccepted($link)) {
            throw new LinkDisabledAfterReview();
        }

        $this->publisher->notify(LinkEvent::Deleted, $link, ['reason' => $caller->isAdmin ? 'admin' : 'owner']);
        $this->repository->remove($link);

        return $link;
    }
}
