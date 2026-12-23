<?php

declare(strict_types=1);

namespace GacelaTest\Feature\Router;

use Closure;
use Gacela\Router\Configure\Bindings;
use Gacela\Router\Configure\Handlers;
use Gacela\Router\Configure\Middlewares;
use Gacela\Router\Configure\Routes;
use Gacela\Router\Entities\Request;
use Gacela\Router\Exceptions\NotFound404Exception;
use Gacela\Router\Exceptions\UnsupportedMiddlewareException;
use Gacela\Router\Middleware\MiddlewareInterface;
use Gacela\Router\Router;
use GacelaTest\Feature\HeaderTestCase;
use GacelaTest\Feature\Router\Fake\Name;
use GacelaTest\Feature\Router\Fake\NameInterface;
use GacelaTest\Feature\Router\Fixtures\FakeMiddleware;
use GacelaTest\Feature\Router\Fixtures\FakeMiddlewareWithDependencies;
use Generator;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

use function Gacela\Router\header;

final class MiddlewareTest extends HeaderTestCase
{
    public function test_middleware_can_modify_response(): void
    {
        $router = new Router(static function (Routes $routes, Middlewares $middlewares): void {
            $middlewares->add(self::createAnonMiddleware('WRAPPED'));

            $routes->get('/', static fn () => 'CONTENT');
        });

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        self::assertSame('[WRAPPED]CONTENT[/WRAPPED]', $output);
    }

    public function test_multiple_middlewares_execute_in_onion_pattern(): void
    {
        $router = new Router(static function (Routes $routes, Middlewares $middlewares): void {
            $middlewares->add(self::createAnonMiddleware('FIRST'));
            $middlewares->add(self::createAnonMiddleware('SECOND'));
            $middlewares->add(self::createAnonMiddleware('THIRD'));

            $routes->get('/', static fn () => 'CORE');
        });

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        // Onion pattern: first middleware added wraps outermost
        self::assertSame('[FIRST][SECOND][THIRD]CORE[/THIRD][/SECOND][/FIRST]', $output);
    }

    public function test_middleware_can_short_circuit_request(): void
    {
        $router = new Router(static function (Routes $routes, Middlewares $middlewares): void {
            $middlewares->add(
                new class() implements MiddlewareInterface {
                    #[Override]
                    public function handle(Request $request, Closure $next): string
                    {
                        // Short-circuit: don't call $next
                        return 'SHORT-CIRCUITED';
                    }
                },
            );

            $routes->get('/', static fn () => 'NEVER REACHED');
        });

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        self::assertSame('SHORT-CIRCUITED', $output);
    }

    public function test_route_specific_middleware_only_applies_to_that_route(): void
    {
        $router = new Router(static function (Routes $routes): void {
            $routes
                ->get('protected', static fn () => 'PROTECTED')
                ->middleware(self::createAnonMiddleware('AUTH'));

            $routes->get('public', static fn () => 'PUBLIC');
        });

        // Test protected route
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/protected';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        self::assertSame('[AUTH]PROTECTED[/AUTH]', $output);

        // Test public route
        $_SERVER['REQUEST_URI'] = '/public';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        self::assertSame('PUBLIC', $output);
    }

    public function test_route_middleware_combines_with_global_middleware(): void
    {
        $router = new Router(static function (Routes $routes, Middlewares $middlewares): void {
            $middlewares->add(self::createAnonMiddleware('GLOBAL'));

            $routes
                ->get('/', static fn () => 'CONTENT')
                ->middleware(self::createAnonMiddleware('ROUTE'));
        });

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        // Global middleware wraps outside route middleware
        self::assertSame('[GLOBAL][ROUTE]CONTENT[/ROUTE][/GLOBAL]', $output);
    }

    public function test_middleware_can_access_request(): void
    {
        $router = new Router(static function (Routes $routes, Middlewares $middlewares): void {
            $middlewares->add(
                new class() implements MiddlewareInterface {
                    #[Override]
                    public function handle(Request $request, Closure $next): string
                    {
                        $path = $request->path();
                        return "[PATH:{$path}]" . $next($request);
                    }
                },
            );

            $routes->get('test-path', static fn () => 'CONTENT');
        });

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/test-path';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        self::assertSame('[PATH:/test-path]CONTENT', $output);
    }

    public function test_middleware_can_be_class_string(): void
    {
        $router = new Router(static function (Routes $routes, Middlewares $middlewares): void {
            $middlewares->add(FakeMiddleware::class);
            $routes->get('/', static fn () => 'CONTENT');
        });

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        self::assertSame('[TEST]CONTENT[/TEST]', $output);
    }

    public function test_route_can_have_multiple_middlewares(): void
    {
        $router = new Router(static function (Routes $routes): void {
            $routes
                ->get('/', static fn () => 'CONTENT')
                ->middleware(self::createAnonMiddleware('ONE'))
                ->middleware(self::createAnonMiddleware('TWO'));
        });

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        self::assertSame('[ONE][TWO]CONTENT[/TWO][/ONE]', $output);
    }

    #[DataProvider('matchedMethodsProvider')]
    public function test_route_middleware_applies_to_every_matched_method(string $requestMethod): void
    {
        $router = new Router(static function (Routes $routes): void {
            $routes
                ->match([Request::METHOD_GET, Request::METHOD_POST], 'multi', static fn () => 'CONTENT')
                ->middleware(self::createAnonMiddleware('MW'));
        });

        $_SERVER['REQUEST_METHOD'] = $requestMethod;
        $_SERVER['REQUEST_URI'] = '/multi';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        self::assertSame('[MW]CONTENT[/MW]', $output);
    }

    public static function matchedMethodsProvider(): Generator
    {
        yield 'GET' => [Request::METHOD_GET];
        yield 'POST' => [Request::METHOD_POST];
    }

    #[DataProvider('anyMethodProvider')]
    public function test_route_middleware_applies_to_every_method_of_an_any_route(string $requestMethod): void
    {
        $router = new Router(static function (Routes $routes): void {
            $routes
                ->any('everything', static fn () => 'CONTENT')
                ->middleware(self::createAnonMiddleware('MW'));
        });

        $_SERVER['REQUEST_METHOD'] = $requestMethod;
        $_SERVER['REQUEST_URI'] = '/everything';

        ob_start();
        $router->run();
        $output = ob_get_clean();

        self::assertSame('[MW]CONTENT[/MW]', $output);
    }

    public static function anyMethodProvider(): Generator
    {
        foreach (Request::ALL_METHODS as $method) {
            // The middleware runs for HEAD as well, but its output is withheld,
            // so it cannot be observed here. HeadRequestTest covers that.
            if ($method === Request::METHOD_HEAD) {
                continue;
            }

            yield $method => [$method];
        }
    }

    public function test_a_class_string_middleware_gets_the_bound_dependencies(): void
    {
        $_SERVER['REQUEST_URI'] = '/expected/uri';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('[Bound]CONTENT');

        $router = new Router(static function (Routes $routes, Bindings $bindings): void {
            $bindings->bind(NameInterface::class, new Name('Bound'));
            $routes->get('expected/uri', static fn (): string => 'CONTENT')
                ->middleware(FakeMiddlewareWithDependencies::class);
        });
        $router->run();
    }

    #[DataProvider('unknownMiddlewareProvider')]
    public function test_an_unknown_middleware_is_named_in_the_error(string $middleware): void
    {
        $_SERVER['REQUEST_URI'] = '/expected/uri';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString(
            "Unknown middleware 'wbe'. Must be a class implementing MiddlewareInterface, or a group name used outside another group.",
        );

        $router = new Router(
            static function (Routes $routes, Middlewares $middlewares, Handlers $handlers) use ($middleware): void {
                $middlewares->group('web', ['wbe']);
                $routes->get('expected/uri', static fn (): string => 'CONTENT')->middleware($middleware);
                $handlers->handle(
                    UnsupportedMiddlewareException::class,
                    static fn (UnsupportedMiddlewareException $exception): string => $exception->getMessage(),
                );
            },
        );
        $router->run();
    }

    public static function unknownMiddlewareProvider(): Generator
    {
        yield 'on the route' => ['wbe'];
        yield 'inside a group' => ['web'];
    }

    #[DataProvider('unmatchedRequestProvider')]
    public function test_a_global_middleware_runs_when_no_route_matches(string $method, string $uri, array $headers): void
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $uri;

        $this->expectOutputString('');

        $router = new Router(static function (Routes $routes, Middlewares $middlewares): void {
            $middlewares->add(self::createHeaderMiddleware('X-Global: yes'));
            $routes->get('known', static fn (): string => 'CONTENT')
                ->middleware(self::createHeaderMiddleware('X-Route: yes'));
        });
        $router->run();

        self::assertSame($headers, array_column($this->headers(), 'header'));
    }

    public static function unmatchedRequestProvider(): Generator
    {
        yield '404' => ['GET', '/nope', ['X-Global: yes', 'HTTP/1.1 404 Not Found']];
        yield '405' => ['POST', '/known', ['X-Global: yes', 'HTTP/1.1 405 Method Not Allowed', 'Allow: GET, HEAD']];
    }

    public function test_a_global_middleware_can_answer_a_request_no_route_matches(): void
    {
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_OPTIONS;
        $_SERVER['REQUEST_URI'] = '/known';

        $this->expectOutputString('PREFLIGHT');

        $router = new Router(static function (Routes $routes, Middlewares $middlewares): void {
            $middlewares->add(new class() implements MiddlewareInterface {
                #[Override]
                public function handle(Request $request, Closure $next): string
                {
                    return $request->isMethod(Request::METHOD_OPTIONS) ? 'PREFLIGHT' : $next($request);
                }
            });
            $routes->get('known', static fn (): string => 'CONTENT');
        });
        $router->run();

        self::assertSame([], $this->headers());
    }

    public function test_a_global_middleware_can_catch_a_404(): void
    {
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;
        $_SERVER['REQUEST_URI'] = '/nope';

        $this->expectOutputString('Caught: Error 404 - Not Found');

        $router = new Router(static function (Middlewares $middlewares): void {
            $middlewares->add(new class() implements MiddlewareInterface {
                #[Override]
                public function handle(Request $request, Closure $next): string
                {
                    try {
                        return $next($request);
                    } catch (NotFound404Exception $exception) {
                        return "Caught: {$exception->getMessage()}";
                    }
                }
            });
        });
        $router->run();
    }

    public function test_an_exception_in_a_global_middleware_reaches_its_handler_before_any_404(): void
    {
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;
        $_SERVER['REQUEST_URI'] = '/nope';

        $this->expectOutputString('Handled: no token');

        $router = new Router(static function (Middlewares $middlewares, Handlers $handlers): void {
            $middlewares->add(new class() implements MiddlewareInterface {
                #[Override]
                public function handle(Request $request, Closure $next): string
                {
                    throw new RuntimeException('no token');
                }
            });
            $handlers->handle(
                RuntimeException::class,
                static fn (RuntimeException $exception): string => "Handled: {$exception->getMessage()}",
            );
        });
        $router->run();
    }

    public function test_a_route_middleware_gets_the_request_a_global_one_passes_on(): void
    {
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;
        $_SERVER['REQUEST_URI'] = '/known';

        $this->expectOutputString('/passed-on');

        $router = new Router(static function (Routes $routes, Middlewares $middlewares): void {
            $middlewares->add(new class() implements MiddlewareInterface {
                #[Override]
                public function handle(Request $request, Closure $next): string
                {
                    $_SERVER['REQUEST_URI'] = '/passed-on';

                    return $next(Request::fromGlobals());
                }
            });
            $routes->get('known', static fn (): string => 'CONTENT')->middleware(new class() implements MiddlewareInterface {
                #[Override]
                public function handle(Request $request, Closure $next): string
                {
                    return $request->path();
                }
            });
        });
        $router->run();
    }

    private static function createHeaderMiddleware(string $header): MiddlewareInterface
    {
        return new class($header) implements MiddlewareInterface {
            public function __construct(
                private readonly string $header,
            ) {
            }

            #[Override]
            public function handle(Request $request, Closure $next): string
            {
                header($this->header);

                return $next($request);
            }
        };
    }

    private static function createAnonMiddleware(string $tag): MiddlewareInterface
    {
        return new class($tag) implements MiddlewareInterface {
            public function __construct(
                private readonly string $tag,
            ) {
            }

            #[Override]
            public function handle(Request $request, Closure $next): string
            {
                return "[{$this->tag}]" . $next($request) . "[/{$this->tag}]";
            }
        };
    }
}
