<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;

/**
 * Storage of the links. Each method writes at once.
 *
 * @author Florian Trayon
 */
interface LinkRepository
{
    /**
     * Finds a link by its identifier, or by its slug when the value is not a UUID v7, with its API key,
     *  its webhook and its MQTT broker.
     */
    public function findOneByIdentifier(string $identifier): ?Link;

    /**
     * Tells whether a link already uses the slug.
     */
    public function isSlugTaken(string $slug): bool;

    /**
     * Writes the new or changed link.
     *
     * @author Florian Trayon
     */
    public function save(Link $link): void;

    /**
     * Deletes the links with their reports, and the API keys that then manage no other link.
     *
     * @author Florian Trayon
     */
    public function remove(Link ...$links): void;

    /**
     * Writes the link without its API key, which nothing brings back, and deletes that key when it manages no other
     *  link.
     *
     * @author Claude
     */
    public function releaseApiKey(Link $link): void;

    /**
     * Gives the stored link a new identifier, in a single transaction: every row referring to the link (its
     *  reports, its visits...) moves to the new identifier, and the former one no longer exists.
     *
     * @return Link The link loaded under its new identifier, with its API key, its webhook and its MQTT broker.
     *
     * @author Claude
     */
    public function replaceId(Link $link, Uuid $id): Link;

    /**
     * Counts a visit of a link holding a visit limit and stamps its visit date, unless it has run out of visits,
     *  in a single write: two concurrent visits cannot both take the last one.
     *
     * @return int|null The visits counted, this one included, or null when the link has run out of visits.
     */
    public function incrementVisits(Link $link): ?int;

    /**
     * Computes again whether a report of the link still waits for an administrator, in a single write:
     *  a report filed meanwhile cannot be missed. The entity receives the new value.
     */
    public function updateReported(Link $link): void;

    /**
     * Writes a new password hash of the link, leaving the rest of the stored link and the entity as they are.
     */
    public function updatePassword(Link $link, string $hashedPassword): void;
}
