<?php

declare(strict_types=1);

namespace App\Domain\Link\Factory;

use DateInterval;
use DateTimeImmutable;
use Random\RandomException;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Entity\LinkApiKey;

/**
 * Creates and rotates the API keys of the links, valid for the time set by the administrator (see
 *  ManagementKeySettings).
 *
 * @author Florian Trayon
 */
final class LinkApiKeyFactory
{
    /**
     * Creates a key valid for this long, for the link it is then set on.
     * The clear value stays on the returned key for the creation response only.
     * @throws RandomException
     *
     * @author Florian Trayon
     */
    public static function create(DateInterval $validity): LinkApiKey
    {
        $plainKey = SecretKey::generate();

        $apiKey = new LinkApiKey();
        $apiKey->key = SecretKey::hash($plainKey);
        $apiKey->plainKey = $plainKey;
        $apiKey->expiresAt = new DateTimeImmutable()->add($validity);

        return $apiKey;
    }

    /**
     * Replaces the value of the key and extends its validity by this long from now.
     * Like a new key, the clear value stays on the returned key for the response of the owner who asked for it:
     *  the daily rotation of the expired keys never discloses it.
     * @throws RandomException
     *
     * @author Florian Trayon
     */
    public static function rotate(LinkApiKey $apiKey, DateInterval $validity): LinkApiKey
    {
        $plainKey = SecretKey::generate();

        $apiKey->key = SecretKey::hash($plainKey);
        $apiKey->plainKey = $plainKey;
        $apiKey->updatedAt = new DateTimeImmutable();
        $apiKey->expiresAt = new DateTimeImmutable()->add($validity);

        return $apiKey;
    }
}
