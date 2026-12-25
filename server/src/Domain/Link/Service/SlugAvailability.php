<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Caller;
use App\Domain\Shared\Message;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\ReservedWords;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Exception\SlugTaken;
use App\Domain\Link\Exception\SlugReserved;
use App\Domain\Link\Exception\TooManyLinks;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Domain\Instance\Service\InstanceSettingsService;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Tells whether a custom slug is still free and allowed, for the slug check of the front-end and before a link takes it.
 */
final readonly class SlugAvailability
{
    public function __construct(
        private LinkRepository $repository,
        private ValidatorInterface $validator,
        private InstanceSettingsService $instanceSettings,
        private LinkCreationAccess $creationAccess
    ) {
    }

    /**
     * Refuses a slug holding a word the administrator reserved, such as `paypal` in `paypal-login`, `pay-pal`,
     *  `paypallogin` or `paypa1` (see ReservedWords). The administrator and an access key granting `reserved_slugs` take any slug.
     * @throws SlugReserved
     *
     * @author Claude
     */
    private function checkReservedWords(Caller $caller, string $slug): void
    {
        if ($caller->isAdmin || $caller->hasCapability(AccessKeyCapability::ReservedSlugs)) {
            return;
        }

        $reservedSlugs = $this->instanceSettings->getSettings()->links->reservedSlugs;
        $reservedWord = ReservedWords::find($slug, $reservedSlugs);

        if ($reservedWord !== null) {
            throw new SlugReserved($slug, $reservedWord);
        }
    }

    /**
     * Refuses a slug shorter or longer than the administrator allows (see CustomSlugSettings), except to them.
     * @throws ValidationFailed
     *
     * @author Claude
     */
    private function checkLength(Caller $caller, string $slug): void
    {
        $customSlugs = $this->instanceSettings->getSettings()->links->customSlugs;
        $isTooShort = strlen($slug) < $customSlugs->minLength;
        $isTooLong = strlen($slug) > $customSlugs->maxLength;

        if ($caller->isAdmin || (!$isTooShort && !$isTooLong)) {
            return;
        }

        $limit = $isTooShort ? $customSlugs->minLength : $customSlugs->maxLength;
        $message = new Message(
            $isTooShort ? LinkOptions::TOO_SHORT_MESSAGE : LinkOptions::TOO_LONG_MESSAGE,
            ['{{ limit }}' => $limit, '%count%' => $limit],
            'validators'
        );

        throw ValidationFailed::single('slug', $isTooShort ? 'TOO_SHORT_ERROR' : 'TOO_LONG_ERROR', $slug, $message);
    }

    /**
     * Tells whether no link uses the slug, nor gave it up unless the administrator lets the links take these again.
     */
    private function isAvailable(string $slug): bool
    {
        $canReuse = $this->instanceSettings->getSettings()->links->customSlugs->reuse;

        return !$this->repository->isSlugTaken($slug, $canReuse);
    }

    /**
     * Tells whether the slug is free, once it is known to be a slug a link could take: an empty or malformed
     *  value is refused rather than answered as available.
     * @throws ValidationFailed When the value breaks a constraint of the slug of a link or a length set by the
     *  administrator, or holds a reserved word.
     */
    public function checkAvailability(Caller $caller, string $slug): bool
    {
        $link = new Link();
        $link->slug = $slug;

        ValidationFailed::throwOnViolations($this->validator->validateProperty($link, 'slug'));
        $this->checkLength($caller, $slug);
        $this->checkReservedWords($caller, $slug);

        return $this->isAvailable($slug);
    }

    /**
     * @throws SlugTaken When another link already uses the slug.
     */
    public function ensureAvailable(string $slug): void
    {
        if (!$this->isAvailable($slug)) {
            throw new SlugTaken($slug);
        }
    }

    /**
     * Makes sure the caller may give this custom slug to a link. A random slug only goes through ensureAvailable().
     * @throws ValidationFailed When it is shorter or longer than the administrator allows.
     * @throws SlugReserved When it holds a word the administrator reserved.
     * @throws SlugTaken When another link already uses it.
     *
     * @author Claude
     */
    public function ensureAllowed(Caller $caller, string $slug): void
    {
        $this->checkLength($caller, $slug);
        $this->checkReservedWords($caller, $slug);
        $this->ensureAvailable($slug);
    }

    /**
     * Makes sure the caller may give this custom slug to an existing link, and counts it as a new link: the former slug
     *  is retired for good, so a single link renamed at will could otherwise use up every name.
     * @throws ValidationFailed When it is shorter or longer than the administrator allows.
     * @throws SlugReserved When it holds a word the administrator reserved.
     * @throws SlugTaken When another link uses it, or used it.
     * @throws TooManyLinks When the client has created or renamed its links of the day.
     *
     * @author Claude
     */
    public function takeForRename(Caller $caller, string $slug): void
    {
        $this->ensureAllowed($caller, $slug);
        $this->creationAccess->consume($caller);
    }
}
