# Routing

## HTTP methods

Every HTTP verb has a helper on `Routes`, plus `any()` (matches every verb) and
`match()` (matches a given list):

```php
$routes->get($path, $controller, $action = '__invoke');
$routes->post(...);    $routes->put(...);      $routes->patch(...);
$routes->delete(...);  $routes->head(...);     $routes->options(...);
$routes->connect(...); $routes->trace(...);

$routes->any($path, $controller, $action = '__invoke');
$routes->match(['GET', 'POST'], $path, $controller, $action = '__invoke');
```

An unknown HTTP method throws `UnsupportedHttpMethodException`.

## Controllers

`$controller` can be:

- a **`class-string`**: the class is instantiated through the container and its
  constructor dependencies are auto-resolved (see [Use it within Gacela](gacela-integration.md)
  and [The request](request.md)),
- an already-built **object**, or
- a **`Closure`**, which is invoked with its path parameters like any action:

```php
$routes->get('users/{id}', static fn (int $id): string => "User #{$id}");
```

`$action` is the method to call, defaulting to `__invoke`. A controller can be a
plain invokable class or expose several actions:

```php
$routes->get('users', UserController::class);            // UserController::__invoke()
$routes->get('users/list', UserController::class, 'all'); // UserController::all()
```

## Path patterns

Paths are matched without a leading slash. `'/'` is the home path. A path is invalid
(throws `MalformedPathException`) when it has a leading or trailing slash, empty
segments (such as `a//b`), or a malformed parameter (see below).

Segments:

- **Static**: `users/active`. Matched literally, so `v1.0/{id}` does not match `/v1X0/5`.
- **Mandatory parameter**: `{name}`
- **Optional parameter**: `{name?}`

A segment is either plain text or exactly one parameter. The name must be a valid PHP
argument name: letters, digits and underscores, not starting with a digit. `v{version}`,
`{id}.json`, `{a}-{b}`, `{}` and `{id` throw `MalformedPathException`, since the text around
a brace would otherwise be ignored and the segment would match anything.

All optional parameters must come after every mandatory one, otherwise the path is
rejected.

An optional parameter is a whole segment: `archive/{year?}` matches `/archive` and
`/archive/2026`, but not `/archives` or `/archive2026`.

```php
$routes->get('users/{id}', UserController::class, 'show');
$routes->get('archive/{year?}', ArchiveController::class, 'list');
$routes->get('posts/{id}/comments/{commentId?}', CommentController::class, 'show');
```

### Custom patterns

The last argument of every route method, `pathPattern`, replaces the regex built from the
path. Use it when a parameter needs a stricter format, or when one segment holds two values:

```php
$routes->get(
    'posts/{year}/{slug}',
    PostController::class,
    pathPattern: '#^/posts/(\d{4})-([a-z]+)$#',   // GET /posts/2026-hello
);
```

The pattern runs on the whole path, leading slash included, and it alone decides the match.
Its capture groups fill the parameters in order: here `2026` is `year` and `hello` is `slug`.
Write any other group as `(?:...)`, so it does not count as a parameter. The
exception is a pattern loose enough to match the path as you wrote it, such as
`#^/(api)/([^/]+)$#` for `api/{id}`: each parameter then takes the group that holds its own
placeholder, so `(api)` is skipped. The path still names the parameters and builds the
[URL of a named route](url-generation.md), so keep the two consistent when you generate URLs.

## Parameters passed to the action

Matched parameters are passed to the action **by name**, converted to the action's
declared argument type. Supported types: `string`, `int`, `float`, `bool`, and any
**backed enum**.

A segment that does not fit its type is refused, not coerced: `/users/abc` for an `int`
argument never reaches the action, rather than arriving as `0`.

| Type | Accepted |
|---|---|
| `int` | an integer with an optional sign and no leading zeros: `7`, `-3`, `+7`. `01` is refused |
| `float` | a number: `2`, `1.5`, `.5`, `1.`, `-2.25`, `1e3`, and `007`, which is `7` |
| `bool` | `1`, `true`, `on`, `yes` for true and `0`, `false`, `off`, `no` for false, in any case |
| backed enum | the backing value of a case |

Spaces around an `int` or `float` value are ignored. Anything else throws `InvalidParamValueException`, which the built-in handler answers with a
**404**: a segment that does not fit the type names no resource. Replace the handler to answer
differently:

```php
$handlers->handle(InvalidParamValueException::class, static fn (): string => 'No such thing');
```

```php
$routes->get('users/{id}', UserController::class, 'show');

final class UserController
{
    public function show(int $id): string
    {
        return "User #{$id}";
    }
}
```

- An optional parameter that is absent from the URL falls back to the argument's
  default value.
- An argument may be nullable: `?int $id = null` takes the value as `int` does, and is
  `null` when the parameter is absent.
- An argument typed `Request` receives [the request](request.md#asking-for-it-in-an-action).
- An argument that nothing fills, such as `$id` on the path `users/{userId}`, throws
  an `ArgumentCountError` that names the action and the path, unless it has a default value.
- An action argument without a type throws `UnsupportedParamTypeException`.
- A parameter typed as something other than the supported scalars or a backed enum
  throws `UnsupportedParamTypeException`. A **pure** enum is not supported, since it
  has no value to match the URL against.

### Backed enums

Type the argument as the enum and the URL segment is resolved to a case:

```php
enum Status: string
{
    case Active = 'active';
    case Archived = 'archived';
}

$routes->get('orders/{status}', OrderController::class, 'list');

final class OrderController
{
    public function list(Status $status): string   // GET /orders/active -> Status::Active
    {
        return $status->name;
    }
}
```

Int-backed enums work the same way; the URL segment must be a valid integer, so
`/orders/abc` is rejected rather than being coerced to `0`.

A URL value with no matching case throws `InvalidEnumValueException`, a subclass of
`InvalidParamValueException`, so the same built-in 404 answers it. It is a clear error
rather than a raw `ValueError`. Map it on its own to whatever response suits you:

```php
$handlers->handle(InvalidEnumValueException::class, static fn (): Response => new Response('No such status', status: 404));
```

Return the response from the handler as above. A handler that **throws**, to
re-route to `NotFound404Exception` for example, does not work: handlers already run inside
the router's catch, so anything thrown there escapes `run()` uncaught.

Path values are percent-decoded before they reach the action, so `/hello/caf%C3%A9%20bar`
gives `'café bar'`. Matching happens first, on the raw path: `%2F` stays inside its segment
and never splits it, so `/hello/a%2Fb` gives `'a/b'` and does not match `hello/{a}/{b}`. A `+`
stays a `+`. Static segments are compared as sent, not decoded.

Each action's signature is read by reflection **once per process** and reused for
every later request to the same `Controller::action`. Signatures are static, so this
is invisible, but it does mean a signature swapped at runtime is not picked up.

## Redirects

```php
$routes->redirect('docs', 'https://gacela-project.com/');       // 302 for any method
$routes->redirect('old', '/new', 301);                          // custom status
$routes->redirect('form', '/thanks', 302, 'POST');              // limited to one method
```

`redirect()` returns the route, so you can chain `->name()` and `->middleware()` as on any other.

## Match order

A path with no `{param}` is **static** and resolves by an exact map lookup, keyed by
HTTP method. A path with a parameter or a custom pattern is **dynamic** and is matched by
regex, scanning only the routes registered for the request's method, in registration order.
The regex runs only when the request path starts with the text before the first parameter.

Two consequences worth knowing:

- A static route wins over a dynamic one that would also match, regardless of which was
  registered first. `$routes->get('users/{id}', ...)` followed by
  `$routes->get('users/me', ...)` resolves `/users/me` to the second.
- Between two dynamic routes that both match, the first registered wins.

```php
$routes->get('users/{id}', UserController::class);   // dynamic
$routes->get('users/me', ProfileController::class);  // static, wins for /users/me
```

## HEAD requests

`HEAD` is served by the matching `GET` route when no `HEAD` route of its own is
registered, as HTTP requires. The route and its middlewares run normally, so every
header they set is sent; only the body is withheld.

```php
$routes->get('page', PageController::class);

// GET  /page  ->  200, headers + body
// HEAD /page  ->  200, headers, empty body
```

- An explicitly registered `HEAD` route takes precedence over the `GET` one.
- `any()` already covers `HEAD`, so it is matched directly.
- The body is withheld for **every** `HEAD` response, error pages included.
- Because a path serving `GET` also serves `HEAD`, `HEAD` appears in the `Allow`
  header of a [405](error-handling.md) for that path.

## Route groups

`group()` registers routes under a shared path prefix, so it is not repeated on
every route:

```php
$routes->group('admin', static function (Routes $routes): void {
    $routes->get('/', DashboardController::class);      // /admin
    $routes->get('users', UserController::class);       // /admin/users
});
```

- `'/'` inside a group is the group's own root, so it resolves to the prefix itself.
- Groups **nest**, composing outermost-first.
- Registrations after the group are unaffected; the prefix only applies inside the
  closure.

```php
$routes->group('admin', static function (Routes $routes): void {
    $routes->group('v1', static function (Routes $routes): void {
        $routes->get('users', UserController::class);   // /admin/v1/users
    });
});

$routes->get('public', PublicController::class);        // /public
```

A prefix may itself contain parameters, which reach the action like any other:

```php
$routes->group('tenants/{tenant}', static function (Routes $routes): void {
    $routes->get('info', TenantController::class, 'info');   // /tenants/acme/info
});
```

The **composed** path is what gets validated, so a prefix with a leading or trailing
slash, or an empty segment, throws `MalformedPathException` naming the full path it
tried to build.

Shared middleware is not part of a group: attach it per route with `->middleware()`,
or define a [middleware group](middleware.md#groups) and reference it by name.

## Named routes

A route can be named and its url built later. See
[Named routes and URLs](url-generation.md).

```php
$routes->get('users/{id}', UserController::class, 'show')->name('user.show');
```

## What happens on no match

If no route matches the current request, the router throws `NotFound404Exception`,
which is handled by the built-in 404 handler. See [Error handling](error-handling.md).
