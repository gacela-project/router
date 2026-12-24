<?php

declare(strict_types=1);

namespace Gacela\Router\Entities;

use Gacela\Container\Container;
use Gacela\Router\Middleware\MiddlewareInterface;
use Gacela\Router\Validators\PathPatternGenerator;
use Stringable;

use function is_object;
use function is_string;

/**
 * @psalm-import-type RawMiddleware from MiddlewareInterface
 */
final class Route
{
    /** @var list<RawMiddleware> */
    private array $middlewares = [];

    private ?string $name = null;

    /** @var array<string> */
    private readonly array $methods;

    /** What every matching path starts with: cheaper to compare than to run the regex. */
    private readonly string $literalPrefix;

    /**
     * @param string|array<string> $methods
     * @param object|class-string $controller
     * @param non-empty-string|null $pathPattern
     */
    public function __construct(
        string|array $methods,
        private readonly string $path,
        private readonly object|string $controller,
        private readonly string $action = '__invoke',
        private ?string $pathPattern = null,
    ) {
        $this->methods = is_string($methods) ? [$methods] : $methods;

        // Without its last slash, since 'custom/{id?}' also matches '/custom'. A
        // custom pattern may match any path, so it has no prefix to rely on.
        $this->literalPrefix = $pathPattern === null
            ? '/' . rtrim(substr($path, 0, strcspn($path, '{')), '/')
            : '';
    }

    /**
     * @psalm-suppress MixedMethodCall
     */
    public function run(Container $container, Request $request): string|Stringable
    {
        $params = (new RouteParams($this, $request, $container))->getAll();

        /** @var object $controller */
        $controller = is_object($this->controller)
            ? $this->controller
            : $container->get($this->controller);

        /** @var mixed $response */
        $response = $controller->{$this->action}(...$params);

        return ResponseNormalizer::normalize($response);
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return object|class-string
     */
    public function controller(): object|string
    {
        return $this->controller;
    }

    public function action(): string
    {
        return $this->action;
    }

    /**
     * @param RawMiddleware $middleware
     */
    public function middleware(MiddlewareInterface|string $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    public function name(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @return list<RawMiddleware>
     */
    public function getMiddlewares(): array
    {
        return $this->middlewares;
    }

    /**
     * @return non-empty-string
     */
    public function getPathPattern(): string
    {
        if ($this->pathPattern === null) {
            $this->pathPattern = PathPatternGenerator::generate($this->path);
        }

        return $this->pathPattern;
    }

    public function requestMatches(Request $request): bool
    {
        return $this->methodMatches($request) && $this->pathMatches($request);
    }

    public function pathMatches(Request $request): bool
    {
        return str_starts_with($request->path(), $this->literalPrefix)
            && preg_match($this->getPathPattern(), $request->path()) === 1;
    }

    private function methodMatches(Request $request): bool
    {
        foreach ($this->methods as $method) {
            if ($request->isMethod($method)) {
                return true;
            }
        }

        return false;
    }
}
