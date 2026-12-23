<?php

declare(strict_types=1);

namespace Gacela\Router\Exceptions;

use RuntimeException;

final class UnsupportedParamTypeException extends RuntimeException
{
    public static function fromType(string $name, string $type): self
    {
        return new self("Unsupported type '{$type}' for param '{$name}'. Must be a scalar or a backed enum.");
    }

    public static function nonTyped(string $name): self
    {
        return new self("Param '{$name}' has no type. Must be a scalar, a backed enum or the Request.");
    }
}
