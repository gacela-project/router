<?php

declare(strict_types=1);

namespace GacelaTest\Feature\Router;

use Gacela\Router\Configure\Handlers;
use Gacela\Router\Configure\Routes;
use Gacela\Router\Entities\Request;
use Gacela\Router\Exceptions\MalformedPathException;
use Gacela\Router\Exceptions\NotFound404Exception;
use Gacela\Router\Exceptions\UnsupportedHttpMethodException;
use Gacela\Router\Router;
use GacelaTest\Feature\Router\Fixtures\FakeController;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RouterMatchTest extends TestCase
{
    public function test_respond_when_everything_matches(): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/expected/uri';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->get('expected/uri', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    public function test_respond_only_the_first_match(): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/expected/uri';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->get('expected/uri', FakeController::class, 'basicAction');
            $routes->get('expected/{param}', FakeController::class, 'stringParamAction');
        });
        $router->run();
    }

    public function test_optional_argument(): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/optional';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->get('optional/{param?}', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    public function test_multiple_optional_argument(): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/optional';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->get('optional/{param1?}/{param2?}', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    public function test_multiple_optional_argument_with_only_first_provided(): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/optional/bob1';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->get('optional/{param1?}/{param2?}', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    public function test_multiple_optional_argument_with_both_provided(): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/optional/bob1/bob2';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->get('optional/{param1?}/{param2?}', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    #[DataProvider('malformedParamSegmentProvider')]
    public function test_throw_malformed_path_exception_due_a_segment_that_is_not_exactly_one_param(string $path): void
    {
        $this->expectException(MalformedPathException::class);
        $this->expectExceptionMessage("Malformed path: '{$path}'.");

        $router = new Router(static function (Routes $routes) use ($path): void {
            $routes->get($path, FakeController::class);
        });
        $router->run();
    }

    public static function malformedParamSegmentProvider(): Generator
    {
        yield 'text before the param' => ['v{version}/{id}'];
        yield 'text after the param' => ['{id}.json'];
        yield 'two params in a segment' => ['{a}-{b}'];
        yield 'no name' => ['users/{}'];
        yield 'unclosed' => ['users/{id'];
    }

    public function test_throw_malformed_path_exception_due_mandatory_argument_after_optional_argument(): void
    {
        $this->expectException(MalformedPathException::class);

        $router = new Router(static function (Routes $routes): void {
            $routes->get('uri/{param1?}/{param2}', FakeController::class);
        });
        $router->run();
    }

    public function test_throw_malformed_path_exception_due_static_part_after_optional_argument(): void
    {
        $this->expectException(MalformedPathException::class);

        $router = new Router(static function (Routes $routes): void {
            $routes->get('uri/{param1?}/alice', FakeController::class);
        });
        $router->run();
    }

    public function test_throw_malformed_path_exception_due_route_start_with_slash(): void
    {
        $this->expectException(MalformedPathException::class);

        $router = new Router(static function (Routes $routes): void {
            $routes->get('/uri', FakeController::class);
        });
        $router->run();
    }

    public function test_throw_malformed_path_exception_due_route_end_with_slash(): void
    {
        $this->expectException(MalformedPathException::class);

        $router = new Router(static function (Routes $routes): void {
            $routes->get('uri/', FakeController::class);
        });
        $router->run();
    }

    public function test_throw_malformed_path_exception_due_empty_part(): void
    {
        $this->expectException(MalformedPathException::class);

        $router = new Router(static function (Routes $routes): void {
            $routes->get('uri//alice', FakeController::class);
        });
        $router->run();
    }

    public function test_throw_malformed_path_exception_due_empty_path(): void
    {
        $this->expectException(MalformedPathException::class);

        $router = new Router(static function (Routes $routes): void {
            $routes->get('', FakeController::class);
        });
        $router->run();
    }

    public function test_mandatory_argument(): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/mandatory/alice';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->get('mandatory/{param1}', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    public function test_mandatory_and_not_provided_optional_argument(): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/mandatory_and_not_provided_optional/alice';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->get('mandatory_and_not_provided_optional/{param1}/{param2?}', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    public function test_mandatory_and_provided_optional_argument(): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/mandatory_and_provided_optional/alice/bob';
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->get('mandatory_and_provided_optional/{param1}/{param2?}', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    #[DataProvider('zeroSegmentProvider')]
    public function test_a_zero_path_segment_registers_and_matches(string $path, string $uri): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org' . $uri;
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes) use ($path): void {
            $routes->get($path, FakeController::class, 'basicAction');
        });
        $router->run();
    }

    public static function zeroSegmentProvider(): Generator
    {
        yield 'only segment' => ['0', '/0'];
        yield 'trailing segment' => ['products/0', '/products/0'];
        yield 'middle segment' => ['page/0/items', '/page/0/items'];
        yield 'leading segment' => ['0/items', '/0/items'];
    }

    public function test_thrown_exception_when_method_does_not_exist(): void
    {
        $this->expectException(UnsupportedHttpMethodException::class);
        $this->expectExceptionMessage(
            "Unsupported HTTP method 'INVALIDNAME'. Must be one of: CONNECT, DELETE, GET, HEAD, OPTIONS, PATCH, POST, PUT, TRACE.",
        );

        $router = new Router(static function (Routes $routes): void {
            $routes->invalidName('invalid', FakeController::class);
        });
        $router->run();
    }

    public function test_thrown_exception_when_no_method_is_given(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No routes were created');

        new Router(static function (Routes $routes): void {
            $routes->match([], 'expected/uri', FakeController::class, 'basicAction');
        });
    }

    #[DataProvider('anyHttpMethodProvider')]
    public function test_any_http_method(string $httpMethod): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/expected/uri';
        $_SERVER['REQUEST_METHOD'] = $httpMethod;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes): void {
            $routes->any('expected/uri', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    public static function anyHttpMethodProvider(): Generator
    {
        foreach (Request::ALL_METHODS as $method) {
            // HEAD matches too, but HTTP forbids it a body, so it cannot assert
            // on output here. HeadRequestTest covers it.
            if ($method === Request::METHOD_HEAD) {
                continue;
            }

            yield $method => [$method];
        }
    }

    #[DataProvider('matchesMethodsProvider')]
    public function test_match_matches_all_its_methods(string $testMethod, array $givenMethods): void
    {
        $_SERVER['REQUEST_URI'] = 'https://example.org/expected/uri';
        $_SERVER['REQUEST_METHOD'] = $testMethod;

        $this->expectOutputString('Expected!');

        $router = new Router(static function (Routes $routes) use ($givenMethods): void {
            $routes->match($givenMethods, 'expected/uri', FakeController::class, 'basicAction');
        });
        $router->run();
    }

    public static function matchesMethodsProvider(): Generator
    {
        yield [Request::METHOD_GET, [Request::METHOD_GET, Request::METHOD_POST]];
        yield [Request::METHOD_POST, [Request::METHOD_GET, Request::METHOD_POST]];
        yield [Request::METHOD_PATCH, [Request::METHOD_PATCH, Request::METHOD_PUT]];
        yield [Request::METHOD_PUT, [Request::METHOD_PATCH, Request::METHOD_PUT]];
    }

    #[DataProvider('customPatternProvider')]
    public function test_a_custom_pattern_decides_the_match_and_fills_the_params(string $uri, string $expected): void
    {
        $_SERVER['REQUEST_URI'] = $uri;
        $_SERVER['REQUEST_METHOD'] = Request::METHOD_GET;

        $this->expectOutputString($expected);

        $router = new Router(static function (Routes $routes, Handlers $handlers): void {
            $routes->get(
                'posts/{year}/{slug}',
                static fn (int $year, string $slug): string => "{$year} {$slug}",
                pathPattern: '#^/posts/(\d{4})-([a-z]+)$#',
            );
            $routes->get(
                'docs/{version}/{page}',
                static fn (string $page, string $version = 'latest'): string => "{$version} {$page}",
                pathPattern: '#^/docs/(?:(v\d+)/)?(.+)$#',
            );
            $routes->get('feed', static fn (): string => 'feed', pathPattern: '#^/feed(?:\.xml)?$#');
            $handlers->handle(NotFound404Exception::class, static fn (): string => 'not found');
        });
        $router->run();
    }

    public static function customPatternProvider(): Generator
    {
        yield 'groups fill the params in order' => ['/posts/2026-hello', '2026 hello'];
        yield 'the pattern refuses' => ['/posts/26-hello', 'not found'];
        yield 'groups that split the path in another way' => ['/docs/v2/intro', 'v2 intro'];
        yield 'an optional group left out' => ['/docs/guide/intro', 'latest guide/intro'];
        yield 'a path with no param' => ['/feed', 'feed'];
        yield 'a path with no param, by pattern only' => ['/feed.xml', 'feed'];
    }
}
