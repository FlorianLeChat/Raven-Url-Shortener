<?php

declare(strict_types=1);

namespace App\Domain\Trust\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Trust\Entity\TrustRequest;
use App\Domain\Link\Exception\TooManyLinks;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\Service\LinkAccessGuard;
use App\Domain\Trust\Enum\TrustRequestStatus;
use App\Domain\Link\Service\LinkCreationAccess;
use App\Domain\Trust\Port\TrustRequestRepository;
use App\Domain\Trust\Exception\LinkAlreadyTrusted;
use App\Domain\Trust\Exception\TrustRequestPending;
use App\Domain\Trust\Exception\TrustRequestTooSoon;
use App\Domain\Instance\Service\InstanceSettingsService;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Files the request of a link owner asking the administrator to trust their link, through its API key.
 *
 * @author Claude
 */
final readonly class RequestTrustService
{
    public function __construct(
        private LinkAccessGuard $accessGuard,
        private ValidatorInterface $validator,
        private TrustRequestRepository $repository,
        private LinkEventPublisher $publisher,
        private LinkCreationAccess $creationAccess,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Validates and saves a pending request once the API key is checked, then sends `link.trust_requested`
     *  with the reason to the operator only: the owner already knows what they asked. A disabled or reported link,
     *  a trusted one, one whose request still waits and one whose previous request is too recent are refused.
     * @throws LinkAlreadyTrusted When the link is already trusted.
     * @throws TrustRequestPending When a request of the link still waits for an administrator.
     * @throws TrustRequestTooSoon When the previous request of the link was sent more recently than the delay the
     *  administrator sets (see TrustRequestSettings).
     * @throws ValidationFailed When the reason holds fewer than 10 or more than 500 characters.
     * @throws TooManyLinks When the client has used its actions of the day.
     *
     * @author Claude
     */
    public function requestTrust(Caller $caller, Link $link, string $reason): TrustRequest
    {
        $this->accessGuard->checkManagement($caller, $link);

        if ($link->trust->granted) {
            throw new LinkAlreadyTrusted();
        }

        $this->checkPreviousRequest($link);

        $request = new TrustRequest($link, $reason);

        ValidationFailed::throwOnViolations($this->validator->validate($request));

        $this->creationAccess->consume($caller);

        $this->repository->save($request);
        $this->publisher->notify(LinkEvent::TrustRequested, $link, [
            'request' => $request->id,
            'reason' => $request->reason
        ]);

        return $request;
    }

    /**
     * Refuses a new request while the previous one still waits for an administrator or is too recent.
     *
     * @throws TrustRequestPending
     * @throws TrustRequestTooSoon
     *
     * @author Claude
     */
    private function checkPreviousRequest(Link $link): void
    {
        $previous = $this->repository->findLatest($link);

        if ($previous === null) {
            return;
        }

        if ($previous->status === TrustRequestStatus::Pending) {
            throw new TrustRequestPending();
        }

        $delay = $this->instanceSettings->getSettings()->trustRequests->delayDays;
        $retryAfter = $previous->createdAt->getTimestamp() + $delay * 86_400 - time();

        if ($retryAfter > 0) {
            throw new TrustRequestTooSoon($retryAfter, $delay);
        }
    }
}
