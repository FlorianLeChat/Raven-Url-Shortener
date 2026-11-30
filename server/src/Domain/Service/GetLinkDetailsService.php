<?php

namespace App\Domain\Service;

use App\Kernel;
use DateTimeImmutable;
use App\Domain\Entity\Link;
use Doctrine\DBAL\Exception;
use App\Domain\Enum\LinkEvent;
use App\Domain\Factory\LinkFactory;
use App\Domain\Enum\MaxVisitsAction;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Service\Abstract\BaseLinkService;
use App\Infrastructure\EventListener\AdminApiKeyListener;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Reads the details of a shortened link for a visitor.
 */
final class GetLinkDetailsService extends BaseLinkService
{
    /**
     * Compares the `Authorization: Password <password>` header with the hash of the link.
     * @throws UnauthorizedHttpException When the header is missing.
     * @throws AccessDeniedHttpException When the password does not match.
     */
    private function checkPassword(Request $request, Link $link): void
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $headerPassword = $request->headers->get('Authorization');

        if (empty($headerPassword)) {
            $message = $this->translator->trans('password.missing', domain: 'link');

            throw new UnauthorizedHttpException('Password', $message);
        }

        /** @var string $storedPassword */
        $storedPassword = $link->password;
        $headerPassword = str_replace('Password ', '', $headerPassword);
        $isValidPassword = LinkFactory::verifyPassword($storedPassword, $headerPassword);

        if (!$isValidPassword) {
            throw new AccessDeniedHttpException($this->translator->trans('password.invalid', domain: 'link'));
        }
    }

    /**
     * Refuses a password sent to a link without one: on a private API, the password replaces the private API key,
     *  so ignoring it would give the details of the link to a request holding neither.
     * @throws BadRequestHttpException When the header carries a password.
     */
    private function checkNoPassword(Request $request): void
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $headerPassword = $request->headers->get('Authorization') ?? '';

        if (str_starts_with($headerPassword, 'Password ')) {
            throw new BadRequestHttpException($this->translator->trans('password.unexpected', domain: 'link'));
        }
    }

    /**
     * Stamps the visit date, which delays the deletion of a link left unvisited for a year.
     * The date is written once a day at most: a day is precise enough for that cleanup,
     *  and a popular link does not cost a database write per visit.
     * @throws UniqueConstraintViolationException|ORMException
     */
    private function saveLinkVisited(Link $link): void
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $visitedAt = $link->visitedAt;
        $isVisitedToday = $visitedAt !== null && $visitedAt >= new DateTimeImmutable('today');

        if ($isVisitedToday) {
            return;
        }

        $link->visitedAt = new DateTimeImmutable();

        $this->repository->save($link, true);
    }

    /**
     * @throws GoneHttpException When the expiration date of the link has passed, or its visit limit is reached.
     */
    private function checkExpiration(Link $link): void
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $expiresAt = $link->expiresAt;
        $isExpired = $expiresAt !== null && $expiresAt <= new DateTimeImmutable();

        if ($isExpired) {
            throw new GoneHttpException($this->translator->trans('expired', domain: 'link'));
        }

        if ($link->hasReachedMaxVisits()) {
            throw new GoneHttpException($this->translator->trans('max_visits_reached', domain: 'link'));
        }
    }

    /**
     * Counts the visit and stamps the visit date in a single conditional update (see LinkRepository),
     *  then copies the new count to the entity for the response.
     * @throws GoneHttpException When a concurrent visit took the last one.
     * @throws Exception
     */
    private function countVisit(Link $link): void
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $visits = $this->repository->incrementVisits($link);

        if ($visits === null) {
            throw new GoneHttpException($this->translator->trans('max_visits_reached', domain: 'link'));
        }

        $link->visits = $visits;
    }

    /**
     * Queues `link.visited`, then `link.max_visits_reached` when this visit took the last one,
     *  and `link.deleted` when the creator chose to delete the link then.
     */
    private function notifyVisit(Link $link, bool $isCountedVisit, bool $isDeletedOnLastVisit): void
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $this->notifier->notify(LinkEvent::Visited, $link);

        if ($isCountedVisit && $link->hasReachedMaxVisits()) {
            $this->notifier->notify(LinkEvent::MaxVisitsReached, $link, ['action' => $link->maxVisitsAction->value]);
        }

        if ($isDeletedOnLastVisit) {
            $this->notifier->notify(LinkEvent::Deleted, $link, ['reason' => 'max_visits']);
        }
    }

    /**
     * Records the visit, then answers the link with its previous visit date.
     * An expired link is refused before the password check: it stays unreachable
     *  until the scheduled cleanup deletes it.
     * The visit limit counts the visits that pass the password check, but not those of an administrator,
     *  which send no event either.
     *  When the creator chose `delete`, the visit taking the last one still gets the link, deleted right after.
     * A counted visit is written by its query alone: nothing flushes the link after it but its deletion,
     *  or the values the entity holds would overwrite the visits counted meanwhile.
     * @throws UniqueConstraintViolationException|ORMException|Exception
     */
    public function getLinkDetails(Request $request, Link $link): Link
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $this->checkExpiration($link);

        $isPasswordProtected = !empty($link->password);
        $isAdmin = $request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN);

        if ($isPasswordProtected && !$isAdmin) {
            $this->checkPassword($request, $link);
        } elseif (!$isPasswordProtected) {
            $this->checkNoPassword($request);
        }

        $isCountedVisit = $link->maxVisits !== null && !$isAdmin;

        if ($isCountedVisit) {
            $this->countVisit($link);
        }

        $isDeletedOnLastVisit = $link->hasReachedMaxVisits() && $link->maxVisitsAction === MaxVisitsAction::Delete;

        if (!$isAdmin) {
            $this->notifyVisit($link, $isCountedVisit, $isDeletedOnLastVisit);
        }

        if ($isDeletedOnLastVisit) {
            $this->repository->remove($link, true);

            return $link;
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
