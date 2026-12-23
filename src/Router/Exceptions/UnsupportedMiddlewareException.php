<?php

declare(strict_types=1);

namespace Gacela\Router\Exceptions;

use RuntimeException;

final class UnsupportedMiddlewareException extends RuntimeException
{
    public static function fromName(string $name): self
    {
        return new self("Unknown middleware '{$name}'. Must be a class implementing MiddlewareInterface, or a group name used outside another group.");
    }
}
