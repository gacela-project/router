<?php

declare(strict_types=1);

namespace Gacela\Router\Exceptions;

use Gacela\Router\Entities\Request;
use RuntimeException;

final class UnsupportedHttpMethodException extends RuntimeException
{
    public static function withName(string $name): self
    {
        return new self("Unsupported HTTP method '{$name}'. Must be one of: " . implode(', ', Request::ALL_METHODS) . '.');
    }
}
