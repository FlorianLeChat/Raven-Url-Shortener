<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use Closure;
use DateTimeImmutable;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Storage of the settings of the instance for the unit tests, held in memory: the test changes the settings it reads
 *  through `$settings` before running the service.
 *
 * @author Claude
 */
final class InMemoryInstanceSettingsRepository implements InstanceSettingsRepository
{
    public InstanceSettings $settings;

    public function __construct()
    {
        $this->settings = new InstanceSettings();
    }

    public function get(): InstanceSettings
    {
        return $this->settings;
    }

    public function save(InstanceSettings $settings): void
    {
        $this->settings = $settings;
    }

    public function consumeSetupToken(string $tokenHash, DateTimeImmutable $now): bool
    {
        return false;
    }

    public function transactional(Closure $operation): mixed
    {
        return $operation();
    }
}
