<?php

declare(strict_types=1);

require_once \dirname(__DIR__) . '/vendor/autoload.php';

use Gacela\Router\Configure\Handlers;
use Gacela\Router\Configure\Middlewares;
use Gacela\Router\Configure\Routes;
use Gacela\Router\Entities\JsonResponse;
use Gacela\Router\Entities\Request;
use Gacela\Router\Entities\Response;
use Gacela\Router\Exceptions\NotFound404Exception;
use Gacela\Router\Middleware\MiddlewareInterface;
use Gacela\Router\Router;
use Gacela\Router\UrlGenerator;

# To run this example locally, you can run in your terminal:
# $ composer serve
# Then open http://localhost:8081, which links to every route below.

enum Status: string
{
    case Active = 'active';
    case Archived = 'archived';
}

function page(string $title, string $body): string
{
    return <<<HTML
        <!doctype html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>{$title}</title>
            <style>
                :root { color-scheme: light dark; }
                body { max-width: 44rem; margin: 3rem auto; padding: 0 1rem; font: 1rem/1.6 system-ui, sans-serif; }
                table { width: 100%; border-collapse: collapse; }
                th, td { padding: .5rem 1rem .5rem 0; border-bottom: 1px solid #8884; text-align: left; vertical-align: top; }
                code, td a { font-family: ui-monospace, monospace; overflow-wrap: anywhere; }
                input, button { font: inherit; padding: .25rem .5rem; }
            </style>
        </head>
        <body>
            <h1>{$title}</h1>
            {$body}
        </body>
        </html>
        HTML;
}

final class HomeController
{
    public function __construct(
        private UrlGenerator $urls,
    ) {
    }

    public function __invoke(): string
    {
        $examples = [
            [$this->urls->generate('user', ['id' => 7]), 'A typed parameter'],
            ['/users/abc', 'The same route with a value that is not an int: 404'],
            [$this->urls->generate('orders', ['status' => Status::Active]), 'A backed enum parameter'],
            [$this->urls->generate('orders'), 'The same route without its optional parameter'],
            [$this->urls->generate('search') . '?q=router', 'The query string, read from the request'],
            [$this->urls->generate('api'), 'An array, sent as JSON'],
            [$this->urls->generate('teapot'), 'A response with its own status and header'],
            [$this->urls->generate('docs'), 'A redirect'],
            ['/nope', 'A page that does not exist'],
        ];

        $rows = '';
        foreach ($examples as [$url, $description]) {
            $rows .= "<tr><td><a href=\"{$url}\">{$url}</a></td><td>{$description}</td></tr>";
        }

        return page('Gacela Router', <<<HTML
            <p>Each link runs one route of <code>example/example.php</code>.</p>
            <table>
                <thead><tr><th scope="col">Try it</th><th scope="col">What it shows</th></tr></thead>
                <tbody>{$rows}</tbody>
            </table>
            <h2>Send a form</h2>
            <form method="post" action="{$this->urls->generate('greet')}">
                <label>Your name <input name="name" required></label>
                <button>Send</button>
            </form>
            HTML);
    }
}

final class NotFoundPage
{
    public function __construct(
        private UrlGenerator $urls,
        private Request $request,
    ) {
    }

    public function __invoke(): Response
    {
        $path = htmlspecialchars($this->request->path());

        return new Response(
            page('Page not found', "<p>Nothing at <code>{$path}</code>. <a href=\"{$this->urls->generate('home')}\">Go home</a></p>"),
            status: 404,
        );
    }
}

// Example middleware that adds a custom header to every matched route
final class TimingMiddleware implements MiddlewareInterface
{
    public function handle(Request $request, Closure $next): string
    {
        $start = microtime(true);
        $response = $next($request);
        $time = round((microtime(true) - $start) * 1000, 2);
        header("X-Response-Time: {$time}ms");
        return $response;
    }
}

$router = new Router(static function (Routes $routes, Middlewares $middlewares, Handlers $handlers): void {
    $middlewares->add(TimingMiddleware::class);
    $handlers->handle(NotFound404Exception::class, NotFoundPage::class);

    $routes->get('/', HomeController::class)->name('home');

    $routes->get('users/{id}', static fn (int $id): string => "User #{$id}")->name('user');

    $routes->get(
        'orders/{status?}',
        static fn (?Status $status = null): string => 'Orders: ' . ($status->name ?? 'all'),
    )->name('orders');

    $routes->get(
        'search',
        static fn (Request $request): string => 'Searching: ' . htmlspecialchars((string) $request->get('q', '')),
    )->name('search');

    $routes->post(
        'greet',
        static fn (Request $request): string => 'Hello, ' . htmlspecialchars((string) $request->get('name', 'you')) . '!',
    )->name('greet');

    $routes->group('api', static function (Routes $routes): void {
        $routes->get('/', static fn (): array => ['hello' => 'world'])->name('api');
        $routes->get(
            'teapot',
            static fn (): JsonResponse => new JsonResponse(['error' => 'I am a teapot'], ['Cache-Control: no-store'], 418),
        )->name('teapot');
    });

    $routes->redirect('docs', 'https://gacela-project.com/')->name('docs');
});

$router->run();
