<?php

declare(strict_types=1);

namespace App\Domain\Trust\Service;

use DateTimeImmutable;
use App\Domain\Shared\Message;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Trust\Entity\TrustRequest;
use App\Domain\Trust\Enum\TrustRequestStatus;
use App\Domain\Trust\Port\TrustRequestRepository;
use App\Domain\Link\Service\LinkModerationService;
use App\Domain\Trust\Exception\TrustRequestAlreadyReviewed;

/**
 * Lists the trust requests and closes them with the decision of an administrator. Reserved to the administrators
 *  (see AdminRouteListener), and called by the console (see TrustRequestCommand).
 *
 * @author Claude
 */
final readonly class ReviewTrustRequestService
{
    /**
     * Decisions an administrator can send: a request cannot be put back to pending.
     */
    private const array REVIEW_STATUSES = [TrustRequestStatus::Accepted, TrustRequestStatus::Rejected];

    public function __construct(
        private TrustRequestRepository $repository,
        private LinkModerationService $moderation
    ) {
    }

    /**
     * Reads a status filter: an empty value lists every request.
     * @throws ValidationFailed When `status` names no status.
     *
     * @author Claude
     */
    public static function parseStatus(string $value): ?TrustRequestStatus
    {
        if ($value === '') {
            return null;
        }

        return TrustRequestStatus::tryFrom($value) ?? throw self::invalidStatus($value);
    }

    /**
     * Builds the refusal of a status, which reuses the translation of the Symfony `Choice` constraint.
     *
     * @author Claude
     */
    private static function invalidStatus(string $value): ValidationFailed
    {
        $message = new Message('The value you selected is not a valid choice.', domain: 'validators');

        return ValidationFailed::single('status', 'NO_SUCH_CHOICE_ERROR', $value, $message);
    }

    /**
     * Lists the requests of the status, every request when none is given, the oldest first.
     *
     * @return TrustRequest[]
     *
     * @author Claude
     */
    public function listRequests(?TrustRequestStatus $status): array
    {
        return $this->repository->findByStatus($status);
    }

    /**
     * Accepts or rejects a pending request. An accepted request marks the link as trusted, which sends
     *  `link.updated` and `link.trusted` (see LinkModerationService); a rejected one changes nothing on the link.
     * @throws ValidationFailed When `status` is neither `accepted` nor `rejected`.
     * @throws TrustRequestAlreadyReviewed When the request has already been reviewed.
     *
     * @author Claude
     */
    public function reviewRequest(TrustRequest $request, string $status): TrustRequest
    {
        if ($request->status !== TrustRequestStatus::Pending) {
            throw new TrustRequestAlreadyReviewed();
        }

        $decision = TrustRequestStatus::tryFrom($status);

        if (!in_array($decision, self::REVIEW_STATUSES, true)) {
            throw self::invalidStatus($status);
        }

        $request->status = $decision;
        $request->reviewedAt = new DateTimeImmutable();

        $this->repository->save($request);

        if ($decision === TrustRequestStatus::Accepted) {
            $this->moderation->setTrusted($request->link, true);
        }

        return $request;
    }
}
