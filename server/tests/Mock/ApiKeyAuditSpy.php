<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use App\Domain\Link\Port\ApiKeyAudit;

/**
 * API key audit of the domain tests: it keeps the outcomes it receives, in order.
 */
final class ApiKeyAuditSpy implements ApiKeyAudit
{
    /**
     * @var list<bool>
     */
    public private(set) array $outcomes = [];

    public function record(bool $isAccepted): void
    {
        $this->outcomes[] = $isAccepted;
    }
}
