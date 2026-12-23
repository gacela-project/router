<?php

declare(strict_types=1);

namespace GacelaTest\Feature\Router\Fixtures;

use Closure;
use Gacela\Router\Entities\Request;
use Gacela\Router\Middleware\MiddlewareInterface;
use GacelaTest\Feature\Router\Fake\NameInterface;
use Override;

final class FakeMiddlewareWithDependencies implements MiddlewareInterface
{
    public function __construct(
        private readonly NameInterface $name,
    ) {
    }

    #[Override]
    public function handle(Request $request, Closure $next): string
    {
        return "[{$this->name->toString()}]" . $next($request);
    }
}
