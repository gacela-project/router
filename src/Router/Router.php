<?php

declare(strict_types=1);

namespace Gacela\Router;

use Closure;
use Gacela\Container\Container;
use Gacela\Router\Configure\Bindings;
use Gacela\Router\Configure\Handlers;
use Gacela\Router\Configure\Middlewares;
use Gacela\Router\Configure\Routes;
use Gacela\Router\Entities\Request;
use Gacela\Router\Entities\ResponseNormalizer;
use Gacela\Router\Entities\Route;
use Gacela\Router\Exceptions\MethodNotAllowed405Exception;
use Gacela\Router\Exceptions\NonCallableHandlerException;
use Gacela\Router\Exceptions\NotFound404Exception;
use Gacela\Router\Exceptions\UnsupportedRouterConfigureCallableParamException;
use Gacela\Router\Middleware\MiddlewareInterface;
use Gacela\Router\Middleware\MiddlewarePipeline;
use Override;
use ReflectionFunction;
use Throwable;

use function is_callable;
use function is_null;

/**
 * @psalm-import-type RawMiddleware from MiddlewareInterface
 * @psalm-import-type ExceptionHandler from Handlers
 */
final class Router implements RouterInterface
{
    private Routes $routes;
    private Bindings $bindings;
    private Handlers $handlers;
    private Middlewares $middlewares;

    public function __construct(?Closure $fn = null)
    {
        $this->routes = new Routes();
        $this->bindings = new Bindings();
        $this->handlers = new Handlers();
        $this->middlewares = new Middlewares();

        // Routes is mutable and shared, so a generator built now still sees
        // every route registered later by the configure closure.
        $this->bindings->bind(UrlGenerator::class, new UrlGenerator($this->routes));

        if (!is_null($fn)) {
            $this->configure($fn);
        }
    }

    #[Override]
    public function configure(Closure $fn): self
    {
        $params = array_map(fn ($param) => match ((string) $param->getType()) {
            Routes::class => $this->routes,
            Bindings::class => $this->bindings,
            Handlers::class => $this->handlers,
            Middlewares::class => $this->middlewares,
            default => throw UnsupportedRouterConfigureCallableParamException::fromName($param),
        }, (new ReflectionFunction($fn))->getParameters());

        $fn(...$params);

        return $this;
    }

    #[Override]
    public function run(): void
    {
        $request = Request::fromGlobals();
        $output = $this->resolveOutput($request);

        // HTTP forbids a body on a HEAD response, error responses included. The
        // route and its middlewares still ran, so their headers are already out.
        if (!$request->isMethod(Request::METHOD_HEAD)) {
            echo $output;
        }
    }

    private function resolveOutput(Request $request): string
    {
        // One container per run, shared by middlewares, controller and handler. It
        // holds the request of this run, unless the user bound their own, so a
        // long-lived router never hands out an earlier one.
        $container = new Container($this->bindings->getAllBindings() + [Request::class => $request]);

        try {
            // The route is looked up inside the global middlewares, so they also run
            // for a 404 or a 405 and can answer before any route is needed.
            return $this->pipeline($container, $this->middlewares->getAll())->handle(
                $request,
                function (Request $passedOn) use ($container, $request): string {
                    $route = $this->findRoute($request);

                    return $this->pipeline($container, $route->getMiddlewares())->handle(
                        $passedOn,
                        static fn (): string => (string) $route->run($container, $request),
                    );
                },
            );
        } catch (Throwable $throwable) {
            return $this->handleThrowable($throwable, $container);
        }
    }

    private function findRoute(Request $request): Route
    {
        $route = $this->routes->findMatching($request);
        if ($route !== null) {
            return $route;
        }

        // The path exists, just not for this method: that is a 405, not a 404.
        $allowedMethods = $this->routes->allowedMethodsFor($request);
        if ($allowedMethods !== []) {
            throw MethodNotAllowed405Exception::fromAllowedMethods($allowedMethods);
        }

        throw new NotFound404Exception();
    }

    private function handleThrowable(Throwable $throwable, Container $container): string
    {
        $handler = $this->findHandler($throwable);

        if (!is_callable($handler)) {
            /** @psalm-suppress MixedAssignment */
            $handler = $container->get($handler);
        }

        if (!is_callable($handler)) {
            throw NonCallableHandlerException::fromException($throwable::class);
        }

        return (string)ResponseNormalizer::normalize($handler($throwable));
    }

    /**
     * The most specific registered handler: the throwable's own class, then each
     * parent class, then the interfaces it implements, and Throwable last, which
     * always has one. An Error has no Exception among its parents, so it never
     * reaches a handler registered for Exception, which may type-hint Exception.
     *
     * @return ExceptionHandler
     */
    private function findHandler(Throwable $throwable): string|callable
    {
        $handlers = $this->handlers->getAllHandlers();

        foreach (self::handlerCandidates($throwable) as $class) {
            if (isset($handlers[$class])) {
                return $handlers[$class];
            }
        }

        return $handlers[Throwable::class];
    }

    /**
     * Most specific first, without Throwable itself: it is the fallback.
     *
     * @return list<class-string>
     */
    private static function handlerCandidates(Throwable $throwable): array
    {
        // Both return false only for a class that does not exist, never for an instance.
        /** @var array<class-string, class-string> $parents */
        $parents = class_parents($throwable);
        /** @var array<class-string, class-string> $interfaces */
        $interfaces = class_implements($throwable);

        return [
            $throwable::class,
            ...array_values($parents),
            ...array_values(array_diff($interfaces, [Throwable::class])),
        ];
    }

    /**
     * @param list<RawMiddleware> $middlewares
     */
    private function pipeline(Container $container, array $middlewares): MiddlewarePipeline
    {
        $resolved = [];

        foreach ($middlewares as $middleware) {
            array_push($resolved, ...$this->middlewares->resolve($middleware));
        }

        return new MiddlewarePipeline($container, $resolved);
    }
}
