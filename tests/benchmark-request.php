<?php

/**
 * Cost of a whole request, in microseconds: the median of many runs.
 *
 *   php tests/benchmark-request.php
 *
 * "boot+run" registers the routes and answers one request, which is what each
 * request costs under PHP-FPM. "run" reuses the router, as a worker process does.
 * To compare two revisions, run it in a worktree of each, one after the other.
 */

declare(strict_types=1);

use Gacela\Router\Configure\Routes;
use Gacela\Router\Router;

require_once \dirname(__DIR__) . '/vendor/autoload.php';

$controller = new class() {
    public function __invoke(): string
    {
        return 'list';
    }

    public function show(int $id): string
    {
        return "item {$id}";
    }
};

$table = static fn (int $resources): Closure => static function (Routes $routes) use ($resources, $controller): void {
    for ($i = 0; $i < $resources; ++$i) {
        $routes->get("api/v1/resource-{$i}", $controller::class);
        $routes->post("api/v1/resource-{$i}", $controller::class);
        $routes->get("api/v1/resource-{$i}/{id}", $controller::class, 'show');
        $routes->delete("api/v1/resource-{$i}/{id}", $controller::class, 'show');
    }
};

$median = static function (Closure $operation): float {
    $samples = [];
    $end = hrtime(true) + 500_000_000;

    while (hrtime(true) < $end) {
        $start = hrtime(true);
        for ($i = 0; $i < 10; ++$i) {
            $operation();
        }
        $samples[] = (hrtime(true) - $start) / 10_000;
    }

    sort($samples);

    return $samples[intdiv(\count($samples), 2)];
};

$results = [];
ob_start(static fn (): string => '');

foreach ([5, 25] as $resources) {
    $configure = $table($resources);
    $router = new Router($configure);
    $last = $resources - 1;

    foreach (['static' => "/api/v1/resource-{$last}", 'param' => "/api/v1/resource-{$last}/7", '404' => '/nope/x'] as $name => $uri) {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $uri;

        $results[] = [
            $resources * 4,
            $name,
            $median(static fn () => (new Router($configure))->run()),
            $median(static fn () => $router->run()),
        ];
    }
}

ob_end_clean();

printf("PHP %s\n\n%6s  %-8s %10s %8s\n", PHP_VERSION, 'routes', 'request', 'boot+run', 'run');
foreach ($results as $row) {
    vprintf("%6d  %-8s %10.2f %8.2f\n", $row);
}
