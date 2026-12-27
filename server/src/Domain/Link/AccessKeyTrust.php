<?php

declare(strict_types=1);

namespace App\Domain\Link;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\TrustSource;
use App\Domain\AccessKey\Enum\AccessKeyCapability;

/**
 * Trusts the links created or changed with an access key granting `trusted_links`.
 *
 * @author Claude
 */
final class AccessKeyTrust
{
    /**
     * Trusts the link when the caller holds such a key. LinkFactory computes the trust again from the URL each time it
     *  changes, so this runs after it. A link already trusted keeps its source.
     *
     * @author Claude
     */
    public static function apply(Caller $caller, Link $link): void
    {
        if (!$link->trust->granted && $caller->hasCapability(AccessKeyCapability::TrustedLinks)) {
            $link->trust->grant(TrustSource::AccessKey);
        }
    }
}
