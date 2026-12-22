<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Conflict;

/**
 * Refusal of a detachment when the management key manages no other link: the link already has its own key, which a
 *  rotation replaces.
 *
 * @author Claude
 */
final class ManagementKeyNotShared extends Conflict
{
    public function __construct()
    {
        parent::__construct('not_shared', translationDomain: 'api_key');
    }
}
