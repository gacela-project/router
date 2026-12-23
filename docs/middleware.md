# Middleware

A middleware wraps the handling of a request: it receives the `Request` and a
`$next` callable, and returns the response string. Call `$next($request)` to continue
the pipeline, or return early to short-circuit it.

```php
use Gacela\Router\Middleware\MiddlewareInterface;
use Gacela\Router\Entities\Request;
use Closure;

final class TimingMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): string
    {
        $start = microtime(true);

        $response = $next($request);

        $ms = round((microtime(true) - $start) * 1000, 2);
        header("X-Response-Time: {$ms}ms");

        return $response;
    }
}
```

## Registering middleware

Global middleware runs for every request:

```php
$middlewares->add(new TimingMiddleware());
```

That includes a request that ends in a 404 or a 405, because the router looks for the route
inside the global middleware. One of them can add a header to every response, or answer
without any route, as a CORS preflight needs:

```php
final class CorsMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): string
    {
        header('Access-Control-Allow-Origin: *');

        if ($request->isMethod(Request::METHOD_OPTIONS)) {
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE');
            header('Access-Control-Allow-Headers: Content-Type, Authorization');
            http_response_code(204);

            return '';
        }

        return $next($request);
    }
}
```

This one answers every `OPTIONS` request, so a route registered with `$routes->options()` never
runs. List the methods and headers your API accepts.

The router looks for the route of the request it received. Passing another `Request` to
`$next()` does not change the route: only the middlewares that run after it see that one.

The 404 and the 405 are exceptions, thrown by `$next($request)`. Code after that call does not
run for them, or for any exception of the action, unless you put it in a `finally`. If you do
not catch the exception, its [handler](error-handling.md) answers.

Per-route middleware runs only for that route (chain it after the route definition):

```php
$routes->get('admin', AdminController::class)->middleware(new AuthMiddleware());
```

When a route is declared for several HTTP methods, the chained middleware covers
every one of them:

```php
$routes->match(['GET', 'POST'], 'admin', AdminController::class)->middleware(new AuthMiddleware());
$routes->any('admin', AdminController::class)->middleware(new AuthMiddleware());
```

## Groups

Define a reusable stack once and reference it by name:

```php
$middlewares->group('web', [
    new SessionMiddleware(),
    new CsrfMiddleware(),
]);

$routes->get('/', HomeController::class)->middleware('web');
```

## Resolution and order

- A middleware can be given as an **instance** or as a **`class-string`**. A class
  string is resolved through the container when the pipeline runs, so its constructor can
  ask for anything you bound with `Bindings`.
- A per-route `->middleware('name')` referencing a defined group expands to that
  group's middlewares. A group cannot contain another group.
- A name that is neither a group nor a class throws `UnsupportedMiddlewareException`.
- **Global middlewares run before route middlewares**, each in registration order.
