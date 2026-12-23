<?php

declare(strict_types=1);

namespace App\Responder;

use DateTimeInterface;
use App\Domain\Shared\Conflict;
use App\Domain\Shared\RateLimited;
use App\Domain\Shared\DomainException;
use App\Domain\Link\Exception\LinkGone;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Shared\InvalidCredential;
use App\Domain\Link\Exception\LinkLocked;
use App\Domain\Shared\CredentialRequired;
use App\Domain\Link\Exception\ApiKeyExpired;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Link\Exception\LinkOptionMissing;
use App\Domain\Link\Exception\UnknownPatchField;
use App\Domain\Link\Exception\SelfReferencingUrl;
use App\Domain\Link\Exception\UnexpectedPassword;
use App\Domain\Instance\Exception\FeatureDisabled;
use App\Domain\Instance\Exception\MailServerFailed;
use App\Domain\Link\Exception\InvalidReminderToken;
use App\Domain\Report\Exception\MaximumReportsReached;
use App\Domain\Link\Exception\ThreatCheckUnavailable;
use App\Domain\AccessKey\Exception\AccessKeyCacheStale;

/**
 * Gives the HTTP status and headers of each domain exception, in one table: the domain never chooses them.
 * A missing credential answers `401` with the `WWW-Authenticate` scheme the caller should use, and a rate limit
 *  answers `429` with `Retry-After`. An API key refused during its grace period answers its rotation deadline in
 *  ROTATION_DEADLINE_HEADER, so a client can offer the rotation.
 */
final class DomainExceptionMapper
{
    /**
     * Header holding the last moment an expired API key can be rotated (ISO 8601).
     *
     * @author Claude
     */
    public const string ROTATION_DEADLINE_HEADER = 'X-RVN-Api-Key-Rotation-Deadline';

    /**
     * Status of each case or group of cases. A case missing here is a server error, as an unknown exception is.
     */
    private const array STATUSES = [
        ValidationFailed::class => Response::HTTP_BAD_REQUEST,
        InvalidReminderToken::class => Response::HTTP_NOT_FOUND,
        UnexpectedPassword::class => Response::HTTP_BAD_REQUEST,
        LinkOptionMissing::class => Response::HTTP_BAD_REQUEST,
        UnknownPatchField::class => Response::HTTP_BAD_REQUEST,
        CredentialRequired::class => Response::HTTP_UNAUTHORIZED,
        InvalidCredential::class => Response::HTTP_FORBIDDEN,
        LinkLocked::class => Response::HTTP_FORBIDDEN,
        FeatureDisabled::class => Response::HTTP_FORBIDDEN,
        Conflict::class => Response::HTTP_CONFLICT,
        LinkGone::class => Response::HTTP_GONE,
        SelfReferencingUrl::class => Response::HTTP_I_AM_A_TEAPOT,
        RateLimited::class => Response::HTTP_TOO_MANY_REQUESTS,
        MaximumReportsReached::class => Response::HTTP_TOO_MANY_REQUESTS,
        MailServerFailed::class => Response::HTTP_BAD_GATEWAY,
        AccessKeyCacheStale::class => Response::HTTP_SERVICE_UNAVAILABLE,
        ThreatCheckUnavailable::class => Response::HTTP_SERVICE_UNAVAILABLE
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
     *  that gives a delay, and the rotation deadline of an expired API key still in its grace period.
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

        if ($exception instanceof ApiKeyExpired && $exception->rotationDeadline !== null) {
            $headers[self::ROTATION_DEADLINE_HEADER] = $exception->rotationDeadline->format(DateTimeInterface::ATOM);
        }

        return $headers;
    }
}
