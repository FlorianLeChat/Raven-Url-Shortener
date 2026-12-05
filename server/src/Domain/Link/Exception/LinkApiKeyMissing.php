<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

/**
 * Refusal of an API key rotation on a link without API key, which only an administrator can reach:
 *  any other caller is refused by LinkAccessGuard first.
 */
final class LinkApiKeyMissing extends LinkOptionMissing
{
    public function __construct()
    {
        parent::__construct('none', translationDomain: 'api_key');
    }
}
