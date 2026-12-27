<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Exception\SlugTaken;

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
     * Tells whether a link uses the slug, or gave it up: no link takes it again, so the short links already shared never
     *  lead to the address of someone else.
     * @param bool $canReuse Whether a slug given up counts as free (see CustomSlugSettings).
     */
    public function isSlugTaken(string $slug, bool $canReuse = false): bool;

    /**
     * Writes the new or changed link. The slug it no longer uses is retired (see isSlugTaken()).
     * @throws SlugTaken When another request gave the slug to another link since it was checked.
     *
     * @author Florian Trayon
     */
    public function save(Link $link): void;

    /**
     * Deletes the links with their reports, and the API keys that then manage no other link. Their slugs are retired (see
     *  isSlugTaken()).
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
     * Computes again whether the pending reports of the link are enough to lock it (see LinkModeration::$reported). A
     *  report filed or reviewed meanwhile cannot be missed. The entity receives the new value.
     * @param Link|null $link Null for every link holding a pending report, once the administrator has changed what locks
     *  a link (see ReportSettings).
     */
    public function updateReported(?Link $link = null): void;

    /**
     * Writes a new password hash of the link, leaving the rest of the stored link and the entity as they are.
     */
    public function updatePassword(Link $link, string $hashedPassword): void;
}
