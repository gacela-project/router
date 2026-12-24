# Changelog

## [Unreleased]

### Changed

- `pathPattern` is typed as `non-empty-string` in the docblocks of the route methods, since an empty pattern never worked. PHPStan and Psalm can report a call that passes a plain `string` variable. Nothing changes at runtime

## [0.16.0](https://github.com/gacela-project/router/compare/0.15.1...0.16.0) - 2026-12-24

### Changed

#### Error messages

- When nothing fills an argument of an action, such as `$id` on the path `users/{userId}`, the `ArgumentCountError` names the argument, the action and the path, and says what can fill it. It pointed at a line inside the router
- The error for an unknown HTTP method, such as `$routes->gett()`, lists the valid ones

#### Requirements

- `gacela-project/container: ^2.3.2` (was `^2.3`), the same minimum as Gacela 2.11. It leaves out 2.3.0, with which a Gacela application that has the file cache on stops when a constructor has an object as a default value
- `ext-filter`, which PHP enables by default. Converting path parameters to `int`, `float` and `bool` already needed it, but `composer.json` did not say so

## [0.15.1](https://github.com/gacela-project/router/compare/0.15.0...0.15.1) - 2026-12-23

### Fixed

- `MiddlewareInterface` says that `$next` takes the `Request` and returns a `string`. PHPStan and Psalm at their strictest level read the result of `$next($request)` as `mixed` and reported every middleware that returned it

## [0.15.0](https://github.com/gacela-project/router/compare/0.14.0...0.15.0) - 2026-12-23

### Added

- An action can take the `Request` as an argument, next to its path parameters. A closure had no way to receive it
- `Response` and `JsonResponse` take a status as their last argument: `new JsonResponse(['error' => '...'], status: 422)`

### Changed

- **BC** Requires `gacela-project/container: ^2.3` (was `^2.1`) and, for the optional Gacela integration, `gacela-project/gacela: ^2.9` (was `^2.4`). `RouterGacelaConfig` needed no change
- **BC** Global middlewares run for every request, also when it ends in a 404 or a 405. The route used to be looked up first, so they never ran for those. A header set before `$next()` is now sent with an error response, and a middleware can answer a request no route matches, such as a CORS preflight. A global middleware that throws or answers early, such as one that checks a token, now does so before a 404
- Registering the routes and answering one request takes 36 to 45% less time, and about half for a 404. Measured with 20 and 100 routes on PHP 8.3 without opcache (see `tests/benchmark-request.php`). Checking a path takes at most one regex instead of several per segment, a dynamic route runs its regex only when the request path starts with the route's own text, the request path is read once per request, and one container serves the whole run
- The built-in 404 handlers send `HTTP/1.1 404 Not Found` instead of `HTTP/1.0`, as the 405 and 500 ones do
- `Routes::redirect()` returns the `Route`, so a redirect can have a name and middleware
- The package no longer ships its development files (`.agnostic-ai/`, `agnostic-ai.yaml`, `infection.json5`)
- `composer serve` opens on a page that links to every example route
- CI also runs on PHP 8.6

### Fixed

- The built-in 500 handler writes the throwable and its stack trace to the PHP error log. It answered with an empty page and left no trace of what had failed
- Middlewares and exception handlers given as a class-string get what you bound with `Bindings`, plus the current `Request` and the `UrlGenerator`, as controllers do. A dependency on a bound interface ended in a 500, and a handler asking for `UrlGenerator` got one that knew no routes
- `?int $id = null`, and any other nullable scalar or backed enum, accepts a path value. It threw `UnsupportedParamTypeException` as soon as the url carried one
- A custom `pathPattern` stricter than its own path, such as `(\d+)` for `{id}`, fills the action's arguments from its groups, in order. They were dropped, and the action failed with an `ArgumentCountError`.
- **BC** A custom `pathPattern` on a path with no `{param}` decides the match. It was ignored and the path was compared as text. Such a route is now dynamic, so a static route for the same path wins over it
- `UrlGenerator` finds a route named after the first url was generated
- An unknown middleware name throws `UnsupportedMiddlewareException` with the name, instead of `Call to a member function handle() on null`
- `UnsupportedParamTypeException` names the argument, and the error for an unsupported `configure()` argument lists `Middlewares` too
- **BC** A path segment that has a brace must be exactly one parameter, `{name}` or `{name?}`, with a name a PHP argument can have. `v{version}/{id}`, `{id}.json`, `{a}-{b}`, `{}`, `{id` and `{user-id}` now throw `MalformedPathException` when the route is registered. They used to be accepted, and a segment such as `v{version}` matched any text because the router ignored what surrounded the braces
- Path params are percent-decoded before they reach the action, and `UrlGenerator` percent-encodes the values it inserts, so a value survives a round trip. `/hello/caf%C3%A9%20bar` used to arrive as `caf%C3%A9%20bar`, and `generate()` returned `/hello/café bar/baz` for `'café bar/baz'`, which splits into two segments. Matching still runs on the raw path, so `%2F` never splits a segment. An empty string for a mandatory param now throws `UrlGenerationException`, and for an optional one it ends the url, since `/users/` never matched the route
- An exception handler may return a `Response`, an `array` or any `Stringable`, as an action can. Returning anything but a `string` used to end the request with a fatal `TypeError` raised inside the router's own catch. An unsupported return type now throws `UnsupportedResponseTypeException`. Both paths share one `ResponseNormalizer`
- A `Closure` registered as a controller receives its path parameters. Its signature was read from the generic `Closure` class, which has no parameters, so `fn (int $id) => ...` failed with an `ArgumentCountError`, and every closure would have shared one cache entry. A closure is now reflected on its own and not cached under a shared key
- **BC** `int`, `float` and `bool` path params are validated instead of cast. `/users/abc` for an `int` argument used to arrive as `0` and `/users/12abc` as `12`; both now throw `InvalidParamValueException` and the action is not called. An `int` with leading zeros (`/page/01`) is refused too, where it used to be read as `1`. `bool` accepts `1`, `0`, `true`, `false`, `on`, `off`, `yes` and `no` in any case, where it used to be whatever `json_decode()` made of the text. A new built-in handler answers `InvalidParamValueException` with a 404, and `InvalidEnumValueException` now extends it, so an unknown enum case is a 404 too instead of the 500 fallback. A handler registered for `InvalidEnumValueException` keeps working
- A handler registered with `Handlers::handle()` now also catches the subclasses of its exception, and the closest registered handler wins: exact class, parent classes, interfaces, then `Throwable`. A `Throwable::class` handler is a true catch-all. The built-in `Exception` handler, which only matched exceptions with no handler of their own and masked a user's `Throwable` one, is gone. The built-in `Throwable` handler now answers 500 for all of them, so the response is unchanged. `Handlers::getAllHandlers()` no longer lists `Exception`
- A controller receives the `Request` of the current `run()`. `Bindings` used to capture one when the router was constructed, so a router built once and run per request, as in a worker process, handed every controller the first request. A `Request` the user binds still takes precedence, and `Bindings` no longer binds one by itself
- Static segments of a route that also has a `{param}` are matched literally. They went into the route regex unquoted, so `v1.0/{id}` matched `/v1X0/5`, and `api(v1)/{id}` or `a+b/{id}` never matched their own path. Routes with no `{param}` were never affected
- A route ending in an optional parameter only matches at a segment boundary. `custom/{id?}` used to match `/customers` (binding `id = ers`) and `/custom5`, shadowing any route registered after it, and now matches only `/custom` and `/custom/{id}`. A route made only of optionals still matches `/`
- `JsonResponse` keeps a `Content-Type` header the caller passes, whatever its case or parameters, instead of sending its own `Content-Type: application/json` after it and overwriting it. `content-type: application/json; charset=utf-8` used to be replaced by the bare default
- A `REQUEST_URI` such as `//evil.example/admin` no longer resolves to the `/admin` route. A uri starting with `/` is now read as sent, up to `?` or `#`, instead of going through `parse_url()`, which took the leading `//` for a host and let the request slip past path rules enforced by a front proxy. Absolute-form uris still go through `parse_url()`, and a path of only slashes still resolves to `/`
- An omitted trailing optional parameter no longer unbinds the mandatory ones before it: `posts/{id}/comments/{commentId?}` called as `/posts/5/comments` now passes `id = 5` instead of failing with an `ArgumentCountError`, and `{a?}/{b?}` called as `/x` binds `a`, not `b`

## [0.14.0](https://github.com/gacela-project/router/compare/0.13.0...0.14.0) - 2026-08-17

### Added

- `Routes::group()` registers routes under a shared path prefix, so it no longer has to be repeated per route. Groups nest and compose outermost-first, `'/'` inside a group resolves to the prefix itself, and a prefix may carry `{params}` that reach the action. The composed path is validated, so a malformed prefix throws `MalformedPathException` naming the full path
- Routes can be named with `->name('user.show')`, and `UrlGenerator::generate()` builds their urls, filling `{params}` by name and omitting absent optionals. `UrlGenerator` is bound automatically, so a controller can type-hint it. Unknown names, duplicate names, missing mandatory params and unsupported param types all throw `UrlGenerationException`
- A path parameter binds to a backed enum when the action argument is typed as one, for both string- and int-backed enums. A URL value with no matching case throws `InvalidEnumValueException` rather than a raw `ValueError`, and an int-backed enum rejects a non-numeric segment instead of coercing it to `0`. Pure enums remain unsupported, having no value to match against
- A controller action may return an `array`, which is wrapped in a `JsonResponse`: the body is JSON-encoded and `Content-Type: application/json` is set. `string`, `Stringable`, `Response` and `JsonResponse` returns are unchanged, and anything else still throws `UnsupportedResponseTypeException`
- `HEAD` requests are served by the matching `GET` route when no `HEAD` route is registered, per HTTP. The route and its middlewares run so their headers are sent, and the body is withheld from every `HEAD` response, error pages included. An explicit `HEAD` route still takes precedence, and `HEAD` is now advertised in the `Allow` header of a 405 for any path serving `GET`
- Requesting a known path with an unregistered HTTP method now responds `405 Method Not Allowed` with an `Allow` header, instead of `404`. Backed by a new `MethodNotAllowed405Exception` (carrying `allowedMethods()`) and a built-in `MethodNotAllowed405ExceptionHandler`, both overridable through `Handlers::handle()`. A path that matches no route under any method is still a `404`
- `Throwable::class` can be registered with `Handlers::handle()` as a catch-all for anything the router does not have a more specific handler for
- `Request::method()` returns the current HTTP method

### Changed

- **BC** Requires PHP `>=8.3` (was `>=8.1`), matching the floor Gacela 2.0 set
- **BC** Requires `gacela-project/container: ^2.1` (was `^0.10`) and, for the optional Gacela integration, `gacela-project/gacela: ^2.4` (was `^1.19`). `RouterGacelaConfig` needed no change: it already used `addBinding()`, the name Gacela 2.0 kept
- Dev tooling moved to PHPUnit 12 and Infection 0.34, and CI runs on PHP 8.3 to 8.5
- Controller action signatures are reflected once per `Controller::action` and cached for the process, instead of on every matched request. Resolving the parameters of a 3-argument action is ~2.5x faster
- Routes with no `{param}` now resolve by an exact map lookup keyed by HTTP method, running no regex at all, and dynamic routes are only scanned within the request's method bucket. With 100 competing routes and the match registered last, a static lookup goes from 101 regex evaluations to 0 (see `tests/benchmark-routing.php`)
- A static route now wins over a dynamic one that would also match, whatever the registration order. Between two dynamic routes the first registered still wins
- A regex metacharacter in a static path is now matched literally. `$routes->get('a.c', ...)` previously also matched `/abc`, because the path was compiled into a regex where `.` was a wildcard

### Fixed

- `RouterRedirectTest`'s three-column data provider fed two tests that declare fewer arguments. PHPUnit 12 reports it; before, the extra columns were silently dropped. Each test now takes a provider yielding exactly what it declares, derived from the one set of cases
- A path segment of `0` is no longer rejected as malformed. `PathValidator` tested segments with `!$part`, and `'0'` is falsy in PHP, so `products/0`, `page/0/items` and `0` all threw `MalformedPathException`
- `Request::path()` no longer throws a `TypeError` when `REQUEST_URI` is missing or malformed. `parse_url()` returns `null` for a uri with no path and `false` for one it cannot parse, neither of which satisfies the `string` return type; all such cases now resolve to `/`. `Request::method()` had the same flaw and returns `''` when `REQUEST_METHOD` is absent or not a string, which matches no route
- `Error` thrown while handling a request is now caught and dispatched to a handler like any `Exception`. `Router::run()` caught only `Exception`, so a `TypeError`, `ArgumentCountError` or `DivisionByZeroError` escaped the `Handlers` mechanism and surfaced as a PHP fatal error page with a 200 status instead of a 500
- `->middleware()` on a route declared with several HTTP methods now applies to all of them. `$routes->match(['GET', 'POST'], ...)` and `$routes->any(...)` used to register one route per method while returning only the first, so the chained middleware silently covered the first method only

## [0.13.0](https://github.com/gacela-project/router/compare/0.12.1...0.13.0) - 2026-07-23

### Added
- Middleware support with `MiddlewareInterface`
- Middleware groups for reusable middleware stacks

### Changed
- Upgrade `gacela-project/gacela` to `^1.19` and `gacela-project/container` to `^0.10`
- `RouterGacelaConfig` now uses `addBindingIf`, so an application can override the `Router`/`RouterInterface` bindings
- Resolve the incoming `Request` once per `run()` and pass it through route matching (removes redundant `Request::fromGlobals()` calls)
- Extract `PathPatternGenerator` and harden `PathValidator`
- Upgrade dev tooling: PHPUnit `^10.5`, PHPStan `^2.2`, Psalm `^6.16`, php-cs-fixer `^3.95`; migrate test metadata to PHP 8 attributes

## [0.12.1](https://github.com/gacela-project/router/compare/0.12.0...0.12.1) - 2023-12-21

- Require PHP `>=8.1`
- Allow an optional default value on `Request::get()`

## [0.12.0](https://github.com/gacela-project/router/compare/0.11.0...0.12.0) - 2023-06-16

- Fix combining mandatory and optional GET arguments

## [0.11.0](https://github.com/gacela-project/router/compare/0.10.0...0.11.0) - 2023-05-20

- Upgrade gacela:^1.4 and container:^0.5


## [0.10.0](https://github.com/gacela-project/router/compare/0.9.0...0.10.0) - 2023-04-27

- Add Infection
- Create RouterInterface
- Group Configure classes in the same dir
- Add adapter RouterGacelaConfig

## [0.9.0](https://github.com/gacela-project/router/compare/0.8.0...0.9.0) - 2023-04-27

- Allow adding routes in different steps
- Unify Router use
- Refactor Router Static Methods

## [0.8.0](https://github.com/gacela-project/router/compare/0.7.0...0.8.0) - 2023-04-24

- Require response to be a string or implements Stringable
- Simplify Route::requestMatches implementation

## [0.7.0](https://github.com/gacela-project/router/compare/0.6.0...0.7.0) - 2023-04-22

- Create JsonResponse
- Allow headers in Response

## [0.6.0](https://github.com/gacela-project/router/compare/0.5.0...0.6.0) - 2023-04-21

- Move and fix 404 tests
- Error handler
- Introspective handling
- Support class handlers
- Add named constructor for UnsupportedHttpMethodException
- Improve readme example

## [0.5.0](https://github.com/gacela-project/router/compare/0.4.0...0.5.0) - 2023-04-18

- Trigger 404 if no Route was found

## [0.4.0](https://github.com/gacela-project/router/compare/0.3.0...0.4.0) - 2023-04-17

- Inject Request in Controller's constructor
- Match route

## [0.3.0](https://github.com/gacela-project/router/compare/0.2.0...0.3.0) - 2023-04-16

- Refactoring structure

## [0.2.0](https://github.com/gacela-project/router/compare/0.1.0...0.2.0) - 2023-04-16

- Create RoutingConfigurator
- Refactor extract class RouteParams
- UnsupportedHttpMethodException if HTTP verb is invalid
- Support all routes with "any"
- Automatically resolve controller dependencies
- Allow redirect routes

## [0.1.0](https://github.com/gacela-project/router/releases/tag/0.1.0) - 2023-04-10

- Initial release
