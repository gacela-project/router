<?php

declare(strict_types=1);

namespace Gacela\Router\Middleware;

use Closure;
use Gacela\Container\Container;
use Gacela\Router\Entities\Request;
use Gacela\Router\Exceptions\UnsupportedMiddlewareException;

use function is_string;

final class MiddlewarePipeline
{
    /**
     * @param list<MiddlewareInterface|class-string<MiddlewareInterface>> $middlewares
     */
    public function __construct(
        private readonly Container $container,
        private readonly array $middlewares = [],
    ) {
    }

    /**
     * @param Closure(Request): string $finalHandler
     */
    public function handle(Request $request, Closure $finalHandler): string
    {
        $pipeline = array_reduce(
            array_reverse($this->middlewares),
            $this->wrap(...),
            $finalHandler,
        );

        return $pipeline($request);
    }

    /**
     * @param Closure(Request): string $next
     * @param MiddlewareInterface|class-string<MiddlewareInterface> $middleware
     *
     * @return Closure(Request): string
     */
    private function wrap(Closure $next, MiddlewareInterface|string $middleware): Closure
    {
        return function (Request $request) use ($next, $middleware): string {
            if (is_string($middleware)) {
                /** @var MiddlewareInterface $instance */
                $instance = $this->container->get($middleware)
                    ?? throw UnsupportedMiddlewareException::fromName($middleware);
            } else {
                $instance = $middleware;
            }

            return $instance->handle($request, $next);
        };
    }
}
