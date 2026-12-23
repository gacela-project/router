<?php

declare(strict_types=1);

namespace Gacela\Router\Validators;

final class PathValidator
{
    private const PARAM_NAME = '[A-Za-z_][A-Za-z0-9_]*';

    /**
     * Whole segments only: plain text or '{name}' in any order, then '{name?}'.
     * Text next to a brace, such as 'v{version}' or '{id', would be ignored by
     * the matcher and turn the segment into a wildcard.
     */
    private const SEGMENTS_PATTERN = '#^(?:(?:[^/{}]+|\{' . self::PARAM_NAME . '\})(?:/|$))*'
        . '(?:\{' . self::PARAM_NAME . '\?\}(?:/|$))*$#D';

    public static function isValid(string $path): bool
    {
        if ($path === '/') {
            return true;
        }

        if ($path === '' || $path[0] === '/' || str_ends_with($path, '/') || str_contains($path, '//')) {
            return false;
        }

        return strpbrk($path, '{}') === false
            || preg_match(self::SEGMENTS_PATTERN, $path) === 1;
    }
}
