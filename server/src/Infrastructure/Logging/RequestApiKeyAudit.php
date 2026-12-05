<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use App\Domain\Link\Port\ApiKeyAudit;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Records the outcome of the API key of a link on the main request (see Credential), where CredentialProcessor
 *  adds it to the log records.
 */
final readonly class RequestApiKeyAudit implements ApiKeyAudit
{
    public function __construct(private RequestStack $requestStack)
    {
    }

    /**
     * Records the outcome on the request being handled. A call outside a request records nothing.
     */
    public function record(bool $isAccepted): void
    {
        $request = $this->requestStack->getMainRequest();

        if ($request !== null) {
            Credential::record($request, Credential::LINK_API_KEY, $isAccepted);
        }
    }
}
