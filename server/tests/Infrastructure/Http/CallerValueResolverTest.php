<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Domain\Shared\Caller;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Http\CallerValueResolver;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Tests of CallerValueResolver.
 */
final class CallerValueResolverTest extends TestCase
{
    public function testOnlyCallerArgumentsAreResolved(): void
    {
        $resolver = new CallerValueResolver();
        $request = new Request();

        $other = $resolver->resolve($request, new ArgumentMetadata('link', 'string', false, false, null));
        $caller = $resolver->resolve($request, new ArgumentMetadata('caller', Caller::class, false, false, null));

        self::assertSame([], $other);
        self::assertContainsOnlyInstancesOf(Caller::class, $caller);
        self::assertCount(1, $caller);
    }
}
