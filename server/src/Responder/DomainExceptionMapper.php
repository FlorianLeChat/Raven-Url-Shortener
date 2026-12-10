<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Shared\RateLimited;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Shared\InvalidCredential;
use App\Domain\Shared\CredentialRequired;
use App\Domain\Link\Exception\LinkLocked;
use App\Domain\Link\Exception\LinkExpired;
use App\Domain\Link\Exception\MaxVisitsReached;
use App\Domain\Link\Exception\UnknownPatchField;
use App\Domain\Link\Exception\LinkOptionMissing;
use App\Domain\Link\Exception\SelfReferencingUrl;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Link\Exception\UnexpectedPassword;
use App\Domain\Report\Exception\DuplicateReport;
use App\Domain\Report\Exception\ReportAlreadyReviewed;
use App\Domain\Report\Exception\MaximumReportsReached;
use App\Domain\AccessKey\Exception\AccessKeyAlreadyRevoked;

/**
 * Gives the HTTP status and headers of each domain exception, in one table: the domain never chooses them.
 * A missing credential answers `401` with the `WWW-Authenticate` scheme the caller should use, and a rate limit
 *  answers `429` with `Retry-After`.
 */
final class DomainExceptionMapper
{
    /**
     * Status of each case or group of cases. A case missing here is a server error, as an unknown exception is.
     */
    private const array STATUSES = [
        ValidationFailed::class => Response::HTTP_BAD_REQUEST,
        UnexpectedPassword::class => Response::HTTP_BAD_REQUEST,
        LinkOptionMissing::class => Response::HTTP_BAD_REQUEST,
        UnknownPatchField::class => Response::HTTP_BAD_REQUEST,
        CredentialRequired::class => Response::HTTP_UNAUTHORIZED,
        InvalidCredential::class => Response::HTTP_FORBIDDEN,
        LinkLocked::class => Response::HTTP_FORBIDDEN,
        DuplicateReport::class => Response::HTTP_CONFLICT,
        ReportAlreadyReviewed::class => Response::HTTP_CONFLICT,
        AccessKeyAlreadyRevoked::class => Response::HTTP_CONFLICT,
        LinkExpired::class => Response::HTTP_GONE,
        MaxVisitsReached::class => Response::HTTP_GONE,
        SelfReferencingUrl::class => Response::HTTP_I_AM_A_TEAPOT,
        RateLimited::class => Response::HTTP_TOO_MANY_REQUESTS,
        MaximumReportsReached::class => Response::HTTP_TOO_MANY_REQUESTS
    ];

    /**
     * HTTP status of the case.
     */
    public function getStatusCode(DomainException $exception): int
    {
        $isCase = static fn (string $class): bool => $exception instanceof $class;
        $statuses = array_filter(self::STATUSES, $isCase, ARRAY_FILTER_USE_KEY);

        return array_values($statuses)[0] ?? Response::HTTP_INTERNAL_SERVER_ERROR;
    }

    /**
     * Headers of the case: `WWW-Authenticate` for a missing credential, `Retry-After` for a rate limit
     *  that gives a delay.
     *
     * @return array<string, string>
     */
    public function getHeaders(DomainException $exception): array
    {
        $headers = [];

        if ($exception instanceof CredentialRequired) {
            $headers['WWW-Authenticate'] = $exception->scheme;
        }

        if ($exception instanceof RateLimited && $exception->retryAfter !== 0) {
            $headers['Retry-After'] = (string) $exception->retryAfter;
        }

        return $headers;
    }
}
