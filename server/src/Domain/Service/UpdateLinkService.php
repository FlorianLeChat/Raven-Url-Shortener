<?php

namespace App\Domain\Service;

use Exception;
use App\Kernel;
use App\Domain\Entity\Link;
use App\Domain\Factory\LinkFactory;
use App\Domain\ValueObject\LinkOptions;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Service\Abstract\BaseLinkService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Updates a shortened link on behalf of its owner.
 * An access key granting `trusted_links` keeps the link trusted whatever its new URL.
 */
final class UpdateLinkService extends BaseLinkService
{
    /**
     * Updates the single field named by `field` once the API key is checked.
     * A disabled or reported link cannot be updated.
     * @throws UniqueConstraintViolationException|ORMException|Exception
     */
    public function patchLink(Request $request, Link $link): Link
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $this->checkApiKey($link, $request);
        $this->checkEnabled($link);
        $this->checkForReports($link);

        $payload = $request->getPayload();
        $field = $payload->getString('field');
        $value = $payload->getString('value');

        if ($field === 'slug') {
            $this->checkSlug($value);
        }

        if ($field === 'expiresAt') {
            $this->checkExpirationFormat($value);
        }

        if ($field === 'maxVisits') {
            LinkOptions::parseMaxVisits($value, $this->translator);
        }

        LinkFactory::patch($link, $field, $value);
        $this->applyAccessKeyTrust($request, $link);

        $this->validateLink($link);
        $this->checkUrl($link->url);

        $this->repository->save($link, true);

        return $link;
    }

    /**
     * Replaces the values of the link once the API key is checked, keeping the current value of every field
     *  and option left out (see LinkOptions).
     * `options.apiManagement` set to false deletes the API key: the link can then no longer be managed, for good.
     * A disabled or reported link cannot be updated.
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function replaceLink(Request $request, Link $link): Link
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $this->checkApiKey($link, $request);
        $this->checkEnabled($link);
        $this->checkForReports($link);

        $payload = $request->getPayload();

        $url = $payload->getString('url', $link->url);
        $slug = $payload->getString('slug', $link->slug);
        $options = LinkOptions::fromRequest($request, $this->translator, $link);

        if ($link->slug !== $slug) {
            $this->checkSlug($slug);
        }

        LinkFactory::update($link, $url, $slug, $options);
        $this->applyAccessKeyTrust($request, $link);

        $this->validateLink($link);
        $this->checkUrl($link->url);

        $apiKey = $link->apiKey;

        if (!$options->apiManagement && $apiKey !== null) {
            $this->entityManager->remove($apiKey);
            $link->apiKey = null;
        }

        $this->repository->save($link, true);

        return $link;
    }
}
