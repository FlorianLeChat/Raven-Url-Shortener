<?php

declare(strict_types=1);

namespace App\Domain\Service\Abstract;

use App\Domain\Entity\Link;
use App\Infrastructure\Http\UrlChecker;
use App\Domain\Enum\AccessKeyCapability;
use Doctrine\ORM\EntityManagerInterface;
use App\Infrastructure\Logging\Credential;
use App\Infrastructure\Security\SecretKey;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Repository\LinkRepository;
use App\Infrastructure\Notifier\LinkEventNotifier;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\EventListener\AccessKeyListener;
use App\Infrastructure\Exception\DataValidationException;
use App\Infrastructure\EventListener\AdminApiKeyListener;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * Checks shared by the services creating or changing a link.
 * Each check throws the HTTP exception the API answers with.
 */
abstract class BaseLinkService
{
    protected readonly LinkRepository $repository;

    public function __construct(
        protected readonly ValidatorInterface $validator,
        protected readonly TranslatorInterface $translator,
        protected readonly UrlChecker $urlChecker,
        protected readonly LinkEventNotifier $notifier,
        protected readonly EntityManagerInterface $entityManager,
    ) {
        $this->repository = $this->entityManager->getRepository(Link::class);
    }

    /**
     * Runs the entity constraints on the link.
     * @throws DataValidationException When at least one constraint fails, with every violation by field.
     */
    protected function validateLink(Link $link): void
    {
        DataValidationException::throwOnViolations($this->validator->validate($link));
    }

    /**
     * Marks the link as trusted when the request carries an access key granting the `trusted_links` capability
     *  (see AccessKeyListener). LinkFactory computes the flag again from the URL each time it changes,
     *  so every service building or changing a link calls this after it.
     */
    protected function applyAccessKeyTrust(Request $request, Link $link): void
    {
        if (AccessKeyListener::hasCapability($request, AccessKeyCapability::TrustedLinks)) {
            $link->trusted = true;
        }
    }

    /**
     * Makes sure the target URL answers (see UrlChecker).
     * @throws DataValidationException When the URL is unreachable or does not answer with a 200 status.
     */
    protected function checkUrl(string $url): void
    {
        $this->urlChecker->check($url);
    }

    /**
     * Makes sure the new or changed destinations of the link accept its events before the link is saved:
     *  the webhook answers the verification ping with its challenge, and the MQTT broker accepts the connection
     *  and acknowledges the ping. A link therefore cannot turn the API against someone else's address.
     * @throws DataValidationException When a destination failed its check, with a violation per destination.
     */
    protected function checkEventDestinations(Link $link): void
    {
        $errors = [];
        $webhook = $link->apiKey?->webhook;
        $broker = $link->apiKey?->mqttBroker;

        if ($webhook !== null && $webhook->isSecretNew && !$this->notifier->verify($link, $webhook)) {
            $errors['webhookUrl'][] = [
                'code' => 'WEBHOOK_VERIFICATION_ERROR',
                'value' => $webhook->url,
                'message' => $this->translator->trans('verification_failed', domain: 'webhook')
            ];
        }

        if ($broker !== null && $broker->isChanged && !$this->notifier->verifyMqtt($link, $broker)) {
            $errors['mqttUrl'][] = [
                'code' => 'MQTT_VERIFICATION_ERROR',
                'value' => $broker->url,
                'message' => $this->translator->trans('mqtt_verification_failed', domain: 'webhook')
            ];
        }

        if ($errors !== []) {
            throw new DataValidationException($errors);
        }
    }

    /**
     * @throws DataValidationException When another link already uses the slug.
     */
    protected function checkSlug(string $slug): void
    {
        $result = $this->repository->findOneBy(['slug' => $slug]);

        if (!empty($result)) {
            $errors = [];
            $errors['slug'][] = [
                'code' => 'DUPLICATE_SLUG_ERROR',
                'value' => $slug,
                'message' => $this->translator->trans('already_used', domain: 'slug')
            ];

            throw new DataValidationException($errors);
        }
    }

    /**
     * @throws AccessDeniedHttpException When the link has been disabled.
     */
    protected function checkEnabled(Link $link): void
    {
        if (!$link->enabled) {
            throw new AccessDeniedHttpException($this->translator->trans('disabled', domain: 'link'));
        }
    }

    /**
     * @throws AccessDeniedHttpException When a report of the link still waits for an administrator.
     */
    protected function checkForReports(Link $link): void
    {
        if ($link->reported) {
            throw new AccessDeniedHttpException($this->translator->trans('reported', domain: 'link'));
        }
    }

    /**
     * Compares the hash of the `Authorization: Bearer <key>` header with the stored hash of the API key of the link,
     *  in constant time. A link without an API key refuses every key.
     * An administrator request manages any link without its key (see AdminApiKeyListener). The outcome is recorded
     *  for the logs (see Credential).
     * @throws UnauthorizedHttpException When the header is missing.
     * @throws AccessDeniedHttpException When the key is malformed or does not match.
     */
    protected function checkApiKey(Link $link, Request $request): void
    {
        if ($request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN)) {
            return;
        }

        $headerApiKey = $request->headers->get('Authorization');

        if (empty($headerApiKey)) {
            Credential::record($request, Credential::LINK_API_KEY, false);

            throw new UnauthorizedHttpException('Bearer', $this->translator->trans('missing', domain: 'api_key'));
        }

        $headerApiKey = str_replace('Bearer ', '', $headerApiKey);
        $storedApiKey = $link->apiKey->key ?? '';
        $isMatchingKey = hash_equals($storedApiKey, SecretKey::hash($headerApiKey));
        $isValidApiKey = SecretKey::isWellFormed($headerApiKey) && $isMatchingKey;

        Credential::record($request, Credential::LINK_API_KEY, $isValidApiKey);

        if (!$isValidApiKey) {
            throw new AccessDeniedHttpException($this->translator->trans('invalid', domain: 'api_key'));
        }
    }
}
