<?php

declare(strict_types=1);

namespace App\Domain\Link\Factory;

use Exception;
use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\TrustedDomains;
use App\Domain\Link\Enum\TrustSource;
use App\Domain\Link\Port\PasswordHasher;
use App\Domain\Link\ValueObject\LinkOptions;
use App\Domain\Link\Exception\UnknownPatchField;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Creates and updates links from the values received by the API.
 * Passwords are hashed by the PasswordHasher, and the trust flag is recomputed from the URL each time it changes. The
 *  password of a creation or of a full update is left to applyPassword(): its hash is slow on purpose, so the services
 *  ask for it once the link has passed their checks.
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
     * Trusts the link when its URL is on a domain the administrator trusts, and withdraws its trust otherwise.
     *
     * @author Claude
     */
    private function applyDomainTrust(Link $link): void
    {
        $domains = $this->instanceSettings->getSettings()->links->trustedDomains;

        if (TrustedDomains::isTrusted($link->url, $domains)) {
            $link->trust->grant(TrustSource::Domain);
        } else {
            $link->trust->withdraw();
        }
    }

    /**
     * Withdraws the trust a link owes to its domain when the redirections of its URL end on a domain the administrator
     *  does not trust: the visitors would reach that site without the warning page.
     * @param string $finalUrl URL the target URL leads to (see LinkCheck).
     *
     * @author Claude
     */
    public function confirmDomainTrust(Link $link, string $finalUrl): void
    {
        $domains = $this->instanceSettings->getSettings()->links->trustedDomains;

        if ($link->trust->source === TrustSource::Domain && !TrustedDomains::isTrustedDestination($finalUrl, $domains)) {
            $link->trust->withdraw();
        }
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
     * Writes the options on the link, except its password (see applyPassword()).
     */
    private static function applyOptions(Link $link, LinkOptions $options): void
    {
        $link->expiresAt = $options->expiresAt;
        $link->maxVisits = $options->maxVisits;
        $link->maxVisitsAction = $options->maxVisitsAction;
    }

    /**
     * Hashes the password on the link. A password left out (null) keeps the current hash: hashing it again would lock
     *  the link. An empty password removes it.
     *
     * @author Claude
     */
    public function applyPassword(Link $link, ?string $password): void
    {
        if ($password !== null) {
            $link->password = $password !== '' ? $this->hasher->hash($password) : null;
        }
    }

    /**
     * Creates a link with its options, except its password (see applyPassword()).
     *
     * @author Florian Trayon
     */
    public function create(string $url, string $slug, LinkOptions $options): Link
    {
        $link = new Link();
        $link->url = $url;
        $link->slug = $slug;

        $this->applyDomainTrust($link);
        self::applyOptions($link, $options);

        return $link;
    }

    /**
     * Replaces every value of the link with the given ones, except its password (see applyPassword()). The link keeps
     *  its trust, whoever granted it, as long as its URL stays the same.
     *
     * @author Florian Trayon
     */
    public function update(Link $link, string $url, string $slug, LinkOptions $options): Link
    {
        $isUrlChanged = $link->url !== $url;

        $link->url = $url;
        $link->slug = $slug;
        $link->updatedAt = new DateTimeImmutable();

        if ($isUrlChanged) {
            $this->applyDomainTrust($link);
        }

        self::applyOptions($link, $options);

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
                $this->applyDomainTrust($link);
                break;

            case 'slug':
                $link->slug = $value;
                break;

            case 'password':
                $this->applyPassword($link, $value);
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
