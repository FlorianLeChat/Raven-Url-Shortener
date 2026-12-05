<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Service;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Exception\SlugTaken;
use App\Tests\Mock\InMemoryLinkRepository;
use Symfony\Component\Validator\Validation;
use App\Domain\Link\Service\SlugAvailability;

/**
 * Tests of SlugAvailability.
 */
final class SlugAvailabilityTest extends TestCase
{
    public function testTakenSlug(): void
    {
        $link = new Link();
        $link->slug = 'taken';

        $repository = new InMemoryLinkRepository();
        $repository->save($link);

        $slugAvailability = new SlugAvailability(
            $repository,
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()
        );
        $slugAvailability->ensureAvailable('free');

        self::assertTrue($slugAvailability->checkAvailability('free'));
        self::assertFalse($slugAvailability->checkAvailability('taken'));

        $this->expectException(SlugTaken::class);

        $slugAvailability->ensureAvailable('taken');
    }
}
