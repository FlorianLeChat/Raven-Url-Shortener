<?php

declare(strict_types=1);

namespace App\Domain\Link\Factory;

use Exception;
use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\TrustedDomains;
use App\Domain\Link\Port\PasswordHasher;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Link\Exception\UnknownPatchField;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Creates and updates links from the values received by the API.
 * Passwords are hashed by the PasswordHasher, and the trust flag is recomputed from the URL each time it changes.
 * API keys are left to the services: deleting one needs the repository.
 *
 * @author Florian Trayon
 */
final readonly class LinkFactory
{
    public function __construct(
        private PasswordHasher $hasher,
        private InstanceSettingsService $instanceSettings
    ) {
    }

    /**
     * Tells whether the URL is on a domain the administrator trusts.
     *
     * @author Claude
     */
    private function isTrusted(string $url): bool
    {
        return TrustedDomains::isTrusted($url, $this->instanceSettings->getSettings()->links->trustedDomains);
    }

    /**
     * Parses a date in any format understood by DateTimeImmutable, in the default time zone.
     * @throws Exception
     *
     * @author Florian Trayon
     */
    private static function parseExpiration(string $expiration): DateTimeImmutable
    {
        return new DateTimeImmutable($expiration);
    }

    /**
     * Writes the options on the link. A password left out keeps the current hash: hashing it again would lock
     *  the link. An empty password removes it.
     */
    private function applyOptions(Link $link, LinkOptions $options): void
    {
        $password = $options->password;

        if ($password !== null) {
            $link->password = $password !== '' ? $this->hasher->hash($password) : null;
        }

        $link->expiresAt = $options->expiresAt;
        $link->maxVisits = $options->maxVisits;
        $link->maxVisitsAction = $options->maxVisitsAction;
    }

    /**
     * Creates a link with its options.
     *
     * @author Florian Trayon
     */
    public function create(string $url, string $slug, LinkOptions $options): Link
    {
        $link = new Link();
        $link->url = $url;
        $link->slug = $slug;
        $link->trusted = $this->isTrusted($url);

        $this->applyOptions($link, $options);

        return $link;
    }

    /**
     * Replaces every value of the link with the given ones.
     *
     * @author Florian Trayon
     */
    public function update(Link $link, string $url, string $slug, LinkOptions $options): Link
    {
        $link->url = $url;
        $link->slug = $slug;
        $link->trusted = $this->isTrusted($url);
        $link->updatedAt = new DateTimeImmutable();

        $this->applyOptions($link, $options);

        return $link;
    }

    /**
     * Updates a single field of the link: `url`, `slug`, `password`, `expiresAt` or `maxVisits`.
     * The services check the format of a date or a number beforehand. An empty value removes the password,
     *  the expiration date or the visit limit, as on a full update.
     * @throws UnknownPatchField When the field cannot be updated this way.
     * @throws Exception
     *
     * @author Florian Trayon
     */
    public function patch(Link $link, string $field, string $value): Link
    {
        $value = trim($value);

        switch ($field) {
            case 'url':
                $link->url = $value;
                $link->trusted = $this->isTrusted($value);
                break;

            case 'slug':
                $link->slug = $value;
                break;

            case 'password':
                $link->password = $value !== '' ? $this->hasher->hash($value) : null;
                break;

            case 'expiresAt':
                $link->expiresAt = $value !== '' ? self::parseExpiration($value) : null;
                break;

            case 'maxVisits':
                $link->maxVisits = $value !== '' ? (int) $value : null;
                break;

            default:
                throw new UnknownPatchField();
        }

        $link->updatedAt = new DateTimeImmutable();

        return $link;
    }
}
