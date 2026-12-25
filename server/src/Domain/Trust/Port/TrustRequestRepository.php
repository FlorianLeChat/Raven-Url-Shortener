<?php

declare(strict_types=1);

namespace App\Domain\Trust\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Trust\Entity\TrustRequest;
use App\Domain\Trust\Enum\TrustRequestStatus;

/**
 * Storage of the trust requests.
 *
 * @author Claude
 */
interface TrustRequestRepository
{
    /**
     * Tells whether a request of the link still waits for an administrator.
     *
     * @author Claude
     */
    public function hasPending(Link $link): bool;

    /**
     * Finds the latest request of the link, whatever its status.
     *
     * @author Claude
     */
    public function findLatest(Link $link): ?TrustRequest;

    /**
     * Lists the requests of the status, every request when none is given, the oldest first, from the offset.
     *
     * @return TrustRequest[]
     *
     * @author Claude
     */
    public function findByStatus(?TrustRequestStatus $status, int $offset, int $limit): array;

    /**
     * Counts the requests of the status, every request when none is given.
     *
     * @author Claude
     */
    public function countByStatus(?TrustRequestStatus $status): int;

    /**
     * Writes the new or changed request at once.
     *
     * @author Claude
     */
    public function save(TrustRequest $request): void;
}
