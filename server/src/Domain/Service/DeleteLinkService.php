<?php

namespace App\Domain\Service;

use App\Kernel;
use App\Domain\Entity\Link;
use App\Domain\Enum\LinkEvent;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Service\Abstract\BaseLinkService;
use App\Infrastructure\EventListener\AdminApiKeyListener;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Deletes a shortened link on behalf of its owner.
 */
final class DeleteLinkService extends BaseLinkService
{
    /**
     * Deletes the link once its API key is checked. A disabled or reported link cannot be deleted.
     * `link.deleted` tells whether the owner or an administrator deleted the link.
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function deleteLink(Request $request, Link $link): Link
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $this->checkApiKey($link, $request);
        $this->checkEnabled($link);
        $this->checkForReports($link);

        $isAdmin = $request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN);

        $this->notifier->notify(LinkEvent::Deleted, $link, ['reason' => $isAdmin ? 'admin' : 'owner']);
        $this->repository->remove($link, true);

        return $link;
    }
}
