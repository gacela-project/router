<?php

declare(strict_types=1);

namespace Gacela\Router\Entities;

use ArgumentCountError;
use BackedEnum;
use Closure;
use Gacela\Container\Container;
use Gacela\Router\Exceptions\InvalidEnumValueException;
use Gacela\Router\Exceptions\InvalidParamValueException;
use Gacela\Router\Exceptions\UnsupportedParamTypeException;
use ReflectionClass;
use ReflectionEnum;
use ReflectionFunction;
use ReflectionNamedType;

use function get_debug_type;
use function is_object;
use function is_subclass_of;

final class RouteParams
{
    /**
     * Signatures never change within a process, so each controller action is
     * reflected once. One entry per unique `Controller::action`.
     *
     * @var array<string, list<array{name: string, type: string, enumBacking: string|null, required: bool}>>
     */
    private static array $actionParamsCache = [];

    /** @var array<string, mixed> */
    private array $params;

    public function __construct(
        private Route $route,
        private Request $request,
        private Container $container,
    ) {
        $this->params = $this->getParams();
    }

    /**
     * @return array<string, mixed>
     */
    public function getAll(): array
    {
        return $this->params;
    }

    /**
     * @return array<string, mixed>
     */
    private function getParams(): array
    {
        $params = [];
        $pathParams = $this->pathParams();

        foreach (self::actionParams($this->route) as $actionParam) {
            ['name' => $paramName, 'type' => $paramType, 'enumBacking' => $enumBacking, 'required' => $required] = $actionParam;

            if ($paramType === Request::class) {
                /**
                 * Through the container, so a Request the user bound wins here too.
                 *
                 * @psalm-suppress MixedAssignment
                 */
                $params[$paramName] = $this->container->get(Request::class);
            } elseif (isset($pathParams[$paramName])) {
                $rawValue = $pathParams[$paramName];

                $params[$paramName] = $enumBacking === null
                    ? self::toScalar($paramName, $paramType, $rawValue)
                    : self::toBackedEnum($paramType, $enumBacking, $rawValue);
            } elseif ($required) {
                throw $this->unfilledArgument($paramName);
            }
        }

        return $params;
    }

    /**
     * The error PHP itself throws for a missing argument, raised before the call
     * so it can name the action and the path.
     */
    private function unfilledArgument(string $name): ArgumentCountError
    {
        $controller = $this->route->controller();
        $class = is_object($controller) ? get_debug_type($controller) : $controller;

        return new ArgumentCountError(
            "Argument '{$name}' of {$class}::{$this->route->action()}() gets no value from the path '{$this->route->path()}'."
            . ' It is filled by the path parameter with the same name (a scalar or a backed enum), the Request or its default value.',
        );
    }

    /**
     * @return array<string, string>
     */
    private function pathParams(): array
    {
        $path = $this->route->path();

        if (!str_contains($path, '{')) {
            return [];
        }

        $pattern = $this->route->getPathPattern();

        preg_match_all('#\{\w+\??\}#', $path, $placeholders);

        // The path matched against its own pattern tells which group holds each
        // param. A custom pattern may not find them all, as '(\d+)' does not find
        // '{id}': its groups then fill the params in order.
        preg_match($pattern, '/' . $path, $names);
        if (array_diff($placeholders[0], $names) !== []) {
            $names = ['', ...$placeholders[0]];
        }

        // Unmatched groups come back as null instead of vanishing, so a trailing
        // optional left out of the request keeps every value at its own position.
        preg_match($pattern, $this->request->path(), $values, PREG_UNMATCHED_AS_NULL);

        unset($names[0]);

        $pathParams = [];
        foreach ($names as $position => $name) {
            $value = $values[$position] ?? null;

            if ($value !== null) {
                $pathParams[trim($name, '{?}')] = rawurldecode($value);
            }
        }

        return $pathParams;
    }

    /**
     * @return list<array{name: string, type: string, enumBacking: string|null, required: bool}>
     */
    private static function actionParams(Route $route): array
    {
        $controller = $route->controller();
        $action = $route->action();

        // Every closure is a Closure, so the class-keyed cache below would give
        // them all one signature. Reflecting a single function is cheap enough.
        if ($controller instanceof Closure) {
            return self::reflectActionParams($controller, $action);
        }

        $controllerClass = is_object($controller) ? $controller::class : $controller;

        // An unresolvable signature throws before assigning, so it is never
        // cached and keeps throwing on later requests, as it did before.
        return self::$actionParamsCache[$controllerClass . '::' . $action]
            ??= self::reflectActionParams($controller, $action);
    }

    /**
     * @param object|class-string $controller
     *
     * @return list<array{name: string, type: string, enumBacking: string|null, required: bool}>
     */
    private static function reflectActionParams(object|string $controller, string $action): array
    {
        $signature = $controller instanceof Closure
            ? new ReflectionFunction($controller)
            : (new ReflectionClass($controller))->getMethod($action);

        $actionParams = [];

        foreach ($signature->getParameters() as $actionParam) {
            $type = $actionParam->getType();

            if ($type === null) {
                throw UnsupportedParamTypeException::nonTyped($actionParam->getName());
            }

            // getName() leaves out the '?', so '?int' takes a path value as 'int' does.
            $paramType = $type instanceof ReflectionNamedType ? $type->getName() : (string)$type;

            $actionParams[] = [
                'name' => $actionParam->getName(),
                'type' => $paramType,
                'enumBacking' => self::enumBackingType($paramType),
                'required' => !$actionParam->isOptional(),
            ];
        }

        return $actionParams;
    }

    /**
     * 'int' or 'string' for a backed enum, null for anything else. Resolved here
     * so it lands in the cache with the rest of the signature, keeping reflection
     * out of the per-request path.
     */
    private static function enumBackingType(string $paramType): ?string
    {
        if (!is_subclass_of($paramType, BackedEnum::class)) {
            return null;
        }

        /** @var class-string<BackedEnum> $paramType */
        return (string)(new ReflectionEnum($paramType))->getBackingType();
    }

    /**
     * A path value is always a string. Casting it would turn 'abc' into 0 and
     * '12abc' into 12, so a value that does not fit its type is refused instead.
     */
    private static function toScalar(string $name, string $type, string $rawValue): string|int|float|bool
    {
        $value = match ($type) {
            'string' => $rawValue,
            'int' => filter_var($rawValue, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
            'float' => filter_var($rawValue, FILTER_VALIDATE_FLOAT, FILTER_NULL_ON_FAILURE),
            'bool' => filter_var($rawValue, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            default => throw UnsupportedParamTypeException::fromType($name, $type),
        };

        return $value ?? throw InvalidParamValueException::forParam($name, $type, $rawValue);
    }

    /**
     * A path value is always a string, so an int-backed enum needs it converted
     * first: under strict_types, tryFrom() would reject the string outright.
     */
    private static function toBackedEnum(string $enumClass, string $enumBacking, string $rawValue): BackedEnum
    {
        /** @var class-string<BackedEnum> $enumClass */
        $backedValue = $enumBacking === 'int'
            // Not a plain (int) cast: that turns 'abc' into 0 and would silently
            // bind a case backed by 0.
            ? filter_var($rawValue, FILTER_VALIDATE_INT)
            : $rawValue;

        $case = $backedValue === false
            ? null
            : $enumClass::tryFrom($backedValue);

        return $case ?? throw InvalidEnumValueException::forEnum($enumClass, $rawValue);
    }
}
