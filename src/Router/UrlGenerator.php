<?php

declare(strict_types=1);

namespace Gacela\Router;

use BackedEnum;
use Gacela\Router\Configure\Routes;
use Gacela\Router\Entities\Route;
use Gacela\Router\Exceptions\UrlGenerationException;

use function is_bool;
use function is_scalar;

final class UrlGenerator
{
    /** @var array<string, Route> */
    private array $named = [];

    public function __construct(
        private readonly Routes $routes,
    ) {
    }

    /**
     * Build the url of a named route, filling its {params} from $params.
     *
     * @param array<string, mixed> $params
     */
    public function generate(string $name, array $params = []): string
    {
        $route = $this->named[$name]
            ?? $this->indexNames()[$name]
            ?? throw UrlGenerationException::unknownName($name);

        $segments = [];

        foreach (explode('/', $route->path()) as $segment) {
            $param = self::paramNameOf($segment);

            if ($param === null) {
                $segments[] = $segment;
                continue;
            }

            // An empty value is as good as none: '/users/' would never match the route.
            $value = isset($params[$param]) ? self::encodedSegment($name, $param, $params[$param]) : '';

            if ($value === '') {
                if (!str_ends_with($segment, '?}')) {
                    throw UrlGenerationException::missingParam($name, $param);
                }

                // Optionals are always trailing, so the url stops here rather
                // than leaving a hole for a later one to fill.
                break;
            }

            $segments[] = $value;
        }

        // The root path is stored as '', which explodes to a single empty
        // segment and so already yields '/'.
        return '/' . implode('/', $segments);
    }

    /**
     * Runs again for any name it does not know yet: a route is named after Routes
     * hands it back, and configure() may add routes once urls have been generated.
     *
     * @return array<string, Route>
     */
    private function indexNames(): array
    {
        $named = [];

        foreach ($this->routes->getAllRoutes() as $route) {
            $name = $route->getName();

            if ($name === null) {
                continue;
            }

            if (isset($named[$name])) {
                throw UrlGenerationException::duplicateName($name);
            }

            $named[$name] = $route;
        }

        return $this->named = $named;
    }

    /**
     * '{id}' and '{id?}' yield 'id'; a literal segment yields null.
     */
    private static function paramNameOf(string $segment): ?string
    {
        if (!str_starts_with($segment, '{') || !str_ends_with($segment, '}')) {
            return null;
        }

        return trim($segment, '{?}');
    }

    /**
     * Percent-encoded, so a '/' or a space in a value stays inside its segment.
     */
    private static function encodedSegment(string $name, string $param, mixed $value): string
    {
        if ($value instanceof BackedEnum) {
            return rawurlencode((string)$value->value);
        }

        if (!is_scalar($value) || is_bool($value)) {
            throw UrlGenerationException::unsupportedParamType($name, $param, get_debug_type($value));
        }

        return rawurlencode((string)$value);
    }
}
