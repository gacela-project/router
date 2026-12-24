<?php

declare(strict_types=1);

namespace Gacela\Router\Validators;

final class PathPatternGenerator
{
    /**
     * @param string $path one that PathValidator accepts, or '' for the root
     *
     * @return non-empty-string
     */
    public static function generate(string $path): string
    {
        if ($path === '') {
            return '#^/?$#';
        }

        $pattern = '';

        foreach (explode('/', $path) as $part) {
            if (!str_starts_with($part, '{')) {
                $pattern .= '/' . preg_quote($part, '#');
            } elseif (str_ends_with($part, '?}')) {
                // The slash lives inside the optional group, so '/custom' and
                // '/custom/5' match but '/customers' and '/custom5' do not.
                $pattern .= '(?:/([^\/]+))?';
            } else {
                $pattern .= '/([^\/]+)';
            }
        }

        // Nothing fixed comes first, so the root has to match on its own too.
        if (str_starts_with($pattern, '(')) {
            return '#^(?:/?|' . $pattern . ')$#';
        }

        return '#^' . $pattern . '$#';
    }
}
