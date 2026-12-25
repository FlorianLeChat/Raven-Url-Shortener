<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Service;

use App\Domain\Shared\Caller;
use PHPUnit\Framework\TestCase;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\ThreatChecker;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Exception\SlugTaken;
use App\Tests\Mock\InMemoryLinkRepository;
use App\Domain\Link\Exception\SlugReserved;
use Symfony\Component\Validator\Validation;
use App\Domain\Link\Port\LinkCreationLimiter;
use App\Domain\Link\Service\SlugAvailability;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Domain\Link\Service\LinkCreationAccess;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Domain\Instance\Service\SafeBrowsingKeyCheck;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use App\Domain\Instance\Service\InstanceSettingsService;

/**
 * Tests of SlugAvailability.
 */
final class SlugAvailabilityTest extends TestCase
{
    /**
     * Builds the service on the links given and the settings of a new instance.
     *
     * @author Claude
     */
    private function createAvailability(
        InMemoryLinkRepository $repository,
        InMemoryInstanceSettingsRepository $storage = new InMemoryInstanceSettingsRepository()
    ): SlugAvailability {
        $settings = new InstanceSettingsService(
            $storage,
            $repository,
            new SafeBrowsingKeyCheck($this->createStub(ThreatChecker::class))
        );

        return new SlugAvailability(
            $repository,
            Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator(),
            $settings,
            new LinkCreationAccess($this->createStub(LinkCreationLimiter::class), $settings)
        );
    }

    public function testTakenSlug(): void
    {
        $caller = new Caller();
        $link = new Link();
        $link->slug = 'taken';

        $repository = new InMemoryLinkRepository();
        $repository->save($link);

        $slugAvailability = $this->createAvailability($repository);
        $slugAvailability->ensureAvailable('free');

        self::assertTrue($slugAvailability->checkAvailability($caller, 'free'));
        self::assertFalse($slugAvailability->checkAvailability($caller, 'taken'));

        $this->expectException(SlugTaken::class);

        $slugAvailability->ensureAvailable('taken');
    }

    #[DataProvider('provideReservedSlugs')]
    public function testReservedSlug(string $slug, string $word): void
    {
        $slugAvailability = $this->createAvailability(new InMemoryLinkRepository());
        $slugAvailability->ensureAllowed(new Caller(true), $slug);
        $slugAvailability->ensureAllowed(new Caller(capabilities: [AccessKeyCapability::ReservedSlugs->value]), $slug);
        $slugAvailability->ensureAllowed(new Caller(), 'supporters-applepie');

        try {
            $slugAvailability->ensureAllowed(new Caller(), $slug);
            self::fail('A reserved slug is accepted.');
        } catch (SlugReserved $exception) {
            $violation = $exception->violations['slug'][0];

            self::assertSame('RESERVED_SLUG_ERROR', $violation->code);
            self::assertSame(['%word%' => $word], $violation->message->parameters);
        }
    }

    /**
     * @return array<string, array{string, string}>
     *
     * @author Claude
     */
    public static function provideReservedSlugs(): array
    {
        return [
            'whole slug' => ['login', 'login'],
            'part, whatever its case' => ['My-PayPal-page', 'paypal'],
            'word cut by a dash' => ['colis-la-poste', 'laposte'],
            'common word' => ['my-support', 'support'],
            'long word inside another' => ['PayPallogin', 'paypal'],
            'long word inside another, cut by a dash' => ['mon-chrono-postfr', 'chronopost'],
            'disguised word' => ['paypa1', 'paypal'],
            'short word glued to another' => ['applelogin', 'apple']
        ];
    }

    #[DataProvider('provideRefusedLengths')]
    public function testLengthOfTheAdministrator(string $slug, string $code, int $limit): void
    {
        $storage = new InMemoryInstanceSettingsRepository();
        $storage->settings->links->customSlugs->minLength = 4;
        $storage->settings->links->customSlugs->maxLength = 8;

        $slugAvailability = $this->createAvailability(new InMemoryLinkRepository(), $storage);
        $slugAvailability->ensureAllowed(new Caller(true), $slug);
        $slugAvailability->ensureAllowed(new Caller(), 'four');
        $slugAvailability->ensureAllowed(new Caller(), 'eight-ch');

        try {
            $slugAvailability->checkAvailability(new Caller(), $slug);
            self::fail('A slug outside the lengths of the administrator is accepted.');
        } catch (ValidationFailed $exception) {
            $violation = $exception->violations['slug'][0];

            self::assertSame($code, $violation->code);
            self::assertSame(['{{ limit }}' => $limit, '%count%' => $limit], $violation->message->parameters);
        }
    }

    /**
     * @return array<string, array{string, string, int}>
     *
     * @author Claude
     */
    public static function provideRefusedLengths(): array
    {
        return [
            'too short' => ['abc', 'TOO_SHORT_ERROR', 4],
            'too long' => ['nine-char', 'TOO_LONG_ERROR', 8]
        ];
    }
}
