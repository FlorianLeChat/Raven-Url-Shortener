<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\LinkRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\Attribute\AsTargetedValueResolver;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Gives the action argument marked `#[ValueResolver(LinkValueResolver::class)]` the link named
 *  by the `{identifier}` of the route, its UUID or its slug (see LinkRepository::findOneByIdentifier()).
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 */
#[AsTargetedValueResolver]
final readonly class LinkValueResolver implements ValueResolverInterface
{
    public function __construct(
        private LinkRepository $repository
    ) {
    }

    /**
     * Finds the link of the route.
     *
     * @return iterable<Link>
     * @throws NotFoundHttpException When no link has this identifier or slug.
     */
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        $identifier = $request->attributes->getString('identifier');
        $link = $this->repository->findOneByIdentifier($identifier);

        if ($link === null) {
            throw new NotFoundHttpException(sprintf('%s object not found.', $argument->getType()));
        }

        return [$link];
    }
}
