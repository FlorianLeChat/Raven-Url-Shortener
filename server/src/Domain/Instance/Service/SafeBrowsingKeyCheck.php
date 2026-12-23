<?php

declare(strict_types=1);

namespace App\Domain\Instance\Service;

use App\Domain\Shared\Message;
use App\Domain\Link\Port\ThreatChecker;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Instance\ValueObject\InstanceSettingsUpdate;

/**
 * Tries a new Google API key before the settings are saved. A key Google refuses would close the creation of links to
 *  everyone but the administrator, who skips the check and would not notice.
 *
 * @author Claude
 */
final readonly class SafeBrowsingKeyCheck
{
    public function __construct(
        private ThreatChecker $threatChecker
    ) {
    }

    /**
     * Refuses the changes when they turn the check on with a new key that Google refuses.
     *
     * @throws ValidationFailed
     *
     * @author Claude
     */
    public function check(InstanceSettingsUpdate $update): void
    {
        $key = trim($update->safeBrowsing->apiKey ?? '');

        if ($key === '' || $update->safeBrowsing?->enabled !== true || $this->threatChecker->acceptsKey($key)) {
            return;
        }

        $message = new Message('safe_browsing_key_refused', domain: 'instance');

        throw ValidationFailed::single('safeBrowsing.apiKey', 'INVALID_KEY_ERROR', null, $message);
    }
}
