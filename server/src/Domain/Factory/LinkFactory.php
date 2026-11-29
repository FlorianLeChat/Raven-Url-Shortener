<?php

namespace App\Domain\Factory;

use Exception;
use DateTimeImmutable;
use App\Domain\Entity\Link;
use App\Domain\ValueObject\LinkOptions;
use App\Infrastructure\Security\TrustedDomains;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Creates and updates links from the values received by the API.
 * Passwords are hashed and the trust flag is recomputed from the URL each time it changes.
 * API keys are left to the services: deleting one needs the entity manager.
 */
final class LinkFactory
{
    private const int HASH_COST = 15;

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
     * The services check the format of a date or a number beforehand.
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
                $link->password = self::hashPassword($value);
                break;

            case 'expiresAt':
                $link->expiresAt = self::parseExpiration($value);
                break;

            case 'maxVisits':
                $link->maxVisits = (int) $value;
                break;

            default:
                throw new BadRequestHttpException();
        }

        $link->updatedAt = new DateTimeImmutable();

        return $link;
    }
}
