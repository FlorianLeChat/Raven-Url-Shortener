<?php

declare(strict_types=1);

namespace App\Domain\Trust\Service;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Trust\Entity\TrustRequest;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\Service\LinkAccessGuard;
use App\Domain\Trust\Port\TrustRequestRepository;
use App\Domain\Trust\Exception\LinkAlreadyTrusted;
use App\Domain\Trust\Exception\TrustRequestPending;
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
        private LinkEventPublisher $publisher
    ) {
    }

    /**
     * Validates and saves a pending request once the API key is checked, then sends `link.trust_requested`
     *  with the reason to the operator only: the owner already knows what they asked. A disabled or reported link,
     *  a trusted one and one whose request still waits are refused.
     * @throws LinkAlreadyTrusted When the link is already trusted.
     * @throws TrustRequestPending When a request of the link still waits for an administrator.
     * @throws ValidationFailed When the reason holds fewer than 10 or more than 500 characters.
     *
     * @author Claude
     */
    public function requestTrust(Caller $caller, Link $link, string $reason): TrustRequest
    {
        $this->accessGuard->checkManagement($caller, $link);

        if ($link->trusted) {
            throw new LinkAlreadyTrusted();
        }

        if ($this->repository->hasPending($link)) {
            throw new TrustRequestPending();
        }

        $request = new TrustRequest($link, $reason);

        ValidationFailed::throwOnViolations($this->validator->validate($request));

        $this->repository->save($request);
        $this->publisher->notify(LinkEvent::TrustRequested, $link, [
            'request' => $request->id,
            'reason' => $request->reason
        ]);

        return $request;
    }
}
