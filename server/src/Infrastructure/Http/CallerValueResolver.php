<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Shared\Caller;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Gives an action argument typed Caller the caller of the request, built from the attributes the listeners set
 *  (AdminApiKeyListener, AccessKeyListener), the `Authorization` header and the negotiated locale.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 */
final readonly class CallerValueResolver implements ValueResolverInterface
{
    /**
     * Builds the caller when the argument asks for one.
     *
     * @return iterable<Caller>
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if ($argument->getType() !== Caller::class) {
            return [];
        }

        $capabilities = $request->attributes->get(AccessKeyListener::CAPABILITIES, []);

        return [new Caller(
            $request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN),
            is_array($capabilities) ? array_values(array_filter($capabilities, 'is_string')) : [],
            $request->headers->get('Authorization') ?? '',
            $request->getLocale()
        )];
    }
}
