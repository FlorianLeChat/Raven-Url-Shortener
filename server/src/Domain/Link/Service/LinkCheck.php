<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\UrlChecker;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Exception\UnreachableUrl;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Checks a new or changed link before it is saved: its entity constraints, then its target URL.
 */
final readonly class LinkCheck
{
    public function __construct(
        private ValidatorInterface $validator,
        private UrlChecker $urlChecker
    ) {
    }

    /**
     * Runs the constraints, then makes sure the target URL answers. The URL of a changed link is checked only
     *  when it differs from the previous one: the stored one was checked when it was set.
     * @param string|null $previousUrl URL of the link before the change, null for a new link.
     * @throws ValidationFailed When at least one constraint fails, with every violation by field.
     * @throws UnreachableUrl When the target URL does not answer.
     */
    public function check(Link $link, ?string $previousUrl = null): void
    {
        ValidationFailed::throwOnViolations($this->validator->validate($link));

        if ($link->url !== $previousUrl) {
            $this->urlChecker->check($link->url);
        }
    }
}
