<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use DateTimeZone;
use DateTimeImmutable;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Port\PasswordHasher;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Enum\MaxVisitsAction;
use App\Domain\Link\Exception\LinkExpired;
use App\Domain\Link\Port\LinkEventPublisher;
use App\Domain\Link\Exception\InvalidPassword;
use App\Domain\Statistics\ValueObject\Visitor;
use App\Domain\Link\Exception\MaxVisitsReached;
use App\Domain\Link\Exception\PasswordRequired;
use App\Domain\Link\Port\PasswordAttemptLimiter;
use App\Domain\Link\Exception\UnexpectedPassword;
use App\Domain\Statistics\Port\VisitCountRepository;
use App\Domain\Link\Exception\TooManyPasswordAttempts;

/**
 * Reads the details of a shortened link for a visitor.
 *
 * @author Florian Trayon
 */
final readonly class GetLinkDetailsService
{
    public function __construct(
        private LinkRepository $repository,
        private LinkEventPublisher $publisher,
        private PasswordHasher $hasher,
        private PasswordAttemptLimiter $attemptLimiter,
        private VisitCountRepository $visitCounts
    ) {
    }

    /**
     * Compares the password the caller presents (`Password <password>`) with the hash of the link, within the limit
     *  of wrong passwords of the PasswordAttemptLimiter, read before the hash. A wrong password counts against it.
     *  A right password hashed with former settings is hashed again (see PasswordHasher::needsRehash())
     *  and written by LinkRepository::updatePassword().
     * @throws PasswordRequired When the caller presents no password.
     * @throws TooManyPasswordAttempts When the client or the link has no attempt left, even for the right password.
     * @throws InvalidPassword When the password does not match.
     *
     * @author Florian Trayon
     */
    private function checkPassword(Caller $caller, Link $link): void
    {
        if (!$caller->hasCredential()) {
            throw new PasswordRequired();
        }

        $headerPassword = $caller->getPassword();

        $hashedPassword = (string) $link->password;

        $this->attemptLimiter->check($link);

        if (!$this->hasher->verify($hashedPassword, $headerPassword)) {
            $this->attemptLimiter->recordFailure($link);

            throw new InvalidPassword();
        }

        if ($this->hasher->needsRehash($hashedPassword)) {
            $this->repository->updatePassword($link, $this->hasher->hash($headerPassword));
        }
    }

    /**
     * Refuses a password sent to a link without one: on a private API, the password replaces the private API key,
     *  so ignoring it would give the details of the link to a request holding neither.
     * @throws UnexpectedPassword When the caller presents a password.
     */
    private function checkNoPassword(Caller $caller): void
    {
        if ($caller->presentsPassword()) {
            throw new UnexpectedPassword();
        }
    }

    /**
     * Stamps the visit date, which delays the deletion of a link left unvisited for a year.
     * The date is written once a day at most: a day is precise enough for that cleanup,
     *  and a popular link does not cost a database write per visit.
     *
     * @author Florian Trayon
     */
    private function saveLinkVisited(Link $link): void
    {
        $visitedAt = $link->visitedAt;
        $isVisitedToday = $visitedAt !== null && $visitedAt >= new DateTimeImmutable('today');

        if ($isVisitedToday) {
            return;
        }

        $link->visitedAt = new DateTimeImmutable();

        $this->repository->save($link);
    }

    /**
     * @throws LinkExpired When the expiration date of the link has passed.
     * @throws MaxVisitsReached When its visit limit is reached.
     */
    private function checkExpiration(Link $link): void
    {
        $expiresAt = $link->expiresAt;
        $isExpired = $expiresAt !== null && $expiresAt <= new DateTimeImmutable();

        if ($isExpired) {
            throw new LinkExpired();
        }

        if ($link->hasReachedMaxVisits()) {
            throw new MaxVisitsReached();
        }
    }

    /**
     * Counts the visit and stamps the visit date in a single conditional update (see LinkRepository),
     *  then copies the new count to the entity for the response.
     * @throws MaxVisitsReached When a concurrent visit took the last one.
     */
    private function countVisit(Link $link): void
    {
        $visits = $this->repository->incrementVisits($link);

        if ($visits === null) {
            throw new MaxVisitsReached();
        }

        $link->visits = $visits;
    }

    /**
     * Queues `link.visited`, then `link.max_visits_reached` when this visit took the last one,
     *  and `link.deleted` when the creator chose to delete the link then.
     */
    private function notifyVisit(Link $link, bool $isCountedVisit, bool $isDeletedOnLastVisit): void
    {
        $this->publisher->notify(LinkEvent::Visited, $link);

        if ($isCountedVisit && $link->hasReachedMaxVisits()) {
            $this->publisher->notify(LinkEvent::MaxVisitsReached, $link, ['action' => $link->maxVisitsAction->value]);
        }

        if ($isDeletedOnLastVisit) {
            $this->publisher->notify(LinkEvent::Deleted, $link, ['reason' => 'max_visits']);
        }
    }

    /**
     * Records the visit, then answers the link with its previous visit date.
     * An expired link, by its date or its visits, stays unreachable until the scheduled cleanup deletes it. It is
     *  refused after the password check, so only a caller who knows the password of a protected link learns that
     *  it expired.
     * A disabled link, or a reported one waiting for its review, is refused to everyone but the administrator, also
     *  before the password check: a refused password then never stands for a link closed meanwhile.
     * The visit limit counts the visits that pass the password check, but not those of an administrator,
     *  which send no event either.
     *  When the creator chose `delete`, the visit taking the last one still gets the link, deleted right after.
     * A counted visit is written by its query alone: nothing flushes the link after it but its deletion,
     *  or the values the entity holds would overwrite the visits counted meanwhile.
     * The statistics count every visit but those of an administrator, in the group of the visitor on the current
     *  UTC day (see VisitCount), except the one deleting the link, whose statistics go with it.
     *
     * @author Florian Trayon
     */
    public function getLinkDetails(Caller $caller, Link $link, Visitor $visitor): Link
    {
        $isPasswordProtected = !empty($link->password);
        $isAdmin = $caller->isAdmin;

        if (!$isAdmin) {
            LinkAccessGuard::checkState($link);
        }

        if ($isPasswordProtected && !$isAdmin) {
            $this->checkPassword($caller, $link);
        } elseif (!$isPasswordProtected) {
            $this->checkNoPassword($caller);
        }

        $this->checkExpiration($link);

        $isCountedVisit = $link->maxVisits !== null && !$isAdmin;

        if ($isCountedVisit) {
            $this->countVisit($link);
        }

        $isDeletedOnLastVisit = $link->hasReachedMaxVisits() && $link->maxVisitsAction === MaxVisitsAction::Delete;

        if (!$isAdmin) {
            $this->notifyVisit($link, $isCountedVisit, $isDeletedOnLastVisit);
        }

        if ($isDeletedOnLastVisit) {
            $this->repository->remove($link);

            return $link;
        }

        if (!$isAdmin) {
            $this->visitCounts->record($link, $visitor, new DateTimeImmutable('today', new DateTimeZone('UTC')));
        }

        if ($isCountedVisit) {
            return $link;
        }

        $currentDate = $link->visitedAt;

        $this->saveLinkVisited($link);
        $link->visitedAt = $currentDate;

        return $link;
    }
}
