<?php

declare(strict_types=1);

namespace App\Domain\Factory;

use Exception;
use DateTimeImmutable;
use App\Domain\Entity\Link;
use App\Domain\ValueObject\LinkOptions;
use App\Infrastructure\Security\TrustedDomains;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Creates and updates links from the values received by the API.
 * Passwords are hashed with bcrypt at cost 13, about a quarter of a second, and the trust flag is recomputed
 *  from the URL each time it changes.
 * API keys are left to the services: deleting one needs the entity manager.
 */
final class LinkFactory
{
    private const int HASH_COST = 13;

    private const string HASH_ALGORITHM = PASSWORD_BCRYPT;

    /**
     * Parses a date in any format understood by DateTimeImmutable, in the default time zone.
     * @throws Exception
     */
    private static function parseExpiration(string $expiration): DateTimeImmutable
    {
        return new DateTimeImmutable($expiration);
    }

    /**
     * Writes the options on the link. A password left out keeps the current hash: hashing it again would lock
     *  the link. An empty password removes it.
     */
    private static function applyOptions(Link $link, LinkOptions $options): void
    {
        $password = $options->password;

        if ($password !== null) {
            $link->password = $password !== '' ? self::hashPassword($password) : null;
        }

        $link->expiresAt = $options->expiresAt;
        $link->maxVisits = $options->maxVisits;
        $link->maxVisitsAction = $options->maxVisitsAction;
    }

    /**
     * Hashes a link password with bcrypt.
     */
    public static function hashPassword(string $password): string
    {
        return password_hash($password, self::HASH_ALGORITHM, ['cost' => self::HASH_COST]);
    }

    /**
     * Tells whether a stored hash was made with another algorithm or cost than the current ones,
     *  so the next successful password check writes it again (see GetLinkDetailsService).
     */
    public static function needsRehash(string $hashedPassword): bool
    {
        return password_needs_rehash($hashedPassword, self::HASH_ALGORITHM, ['cost' => self::HASH_COST]);
    }

    /**
     * Tells whether the plain password matches the stored hash.
     */
    public static function verifyPassword(string $hashedPassword, string $plainPassword): bool
    {
        return password_verify($plainPassword, $hashedPassword);
    }

    /**
     * Creates a link with its options.
     */
    public static function create(string $url, string $slug, LinkOptions $options): Link
    {
        $link = new Link();
        $link->url = $url;
        $link->slug = $slug;
        $link->trusted = TrustedDomains::isTrusted($url);

        self::applyOptions($link, $options);

        return $link;
    }

    /**
     * Replaces every value of the link with the given ones.
     */
    public static function update(Link $link, string $url, string $slug, LinkOptions $options): Link
    {
        $link->url = $url;
        $link->slug = $slug;
        $link->trusted = TrustedDomains::isTrusted($url);
        $link->updatedAt = new DateTimeImmutable();

        self::applyOptions($link, $options);

        return $link;
    }

    /**
     * Updates a single field of the link: `url`, `slug`, `password`, `expiresAt` or `maxVisits`.
     * The services check the format of a date or a number beforehand. An empty value removes the password,
     *  the expiration date or the visit limit, as on a full update.
     * @throws BadRequestHttpException When the field cannot be updated this way.
     * @throws Exception
     */
    public static function patch(Link $link, string $field, string $value): Link
    {
        $value = trim($value);

        switch ($field) {
            case 'url':
                $link->url = $value;
                $link->trusted = TrustedDomains::isTrusted($value);
                break;

            case 'slug':
                $link->slug = $value;
                break;

            case 'password':
                $link->password = $value !== '' ? self::hashPassword($value) : null;
                break;

            case 'expiresAt':
                $link->expiresAt = $value !== '' ? self::parseExpiration($value) : null;
                break;

            case 'maxVisits':
                $link->maxVisits = $value !== '' ? (int) $value : null;
                break;

            default:
                throw new BadRequestHttpException();
        }

        $link->updatedAt = new DateTimeImmutable();

        return $link;
    }
}
