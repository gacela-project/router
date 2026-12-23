<?php

declare(strict_types=1);

namespace Gacela\Router\Configure;

use Gacela\Router\Exceptions\InvalidParamValueException;
use Gacela\Router\Exceptions\MethodNotAllowed405Exception;
use Gacela\Router\Exceptions\NotFound404Exception;
use Gacela\Router\Handlers\FallbackExceptionHandler;
use Gacela\Router\Handlers\InvalidParamValueExceptionHandler;
use Gacela\Router\Handlers\MethodNotAllowed405ExceptionHandler;
use Gacela\Router\Handlers\NotFound404ExceptionHandler;
use Throwable;

/**
 * @psalm-type ExceptionHandler = callable|class-string
 */
final class Handlers
{
    /** @var array<class-string, ExceptionHandler> */
    private array $handlers = [];

    public function __construct()
    {
        $this->addBuiltInHandlers();
    }
    /**
     * @param class-string<Throwable> $exception
     * @param ExceptionHandler $handler
     */
    public function handle(string $exception, callable|string $handler): self
    {
        $this->handlers[$exception] = $handler;
        return $this;
    }

    /**
     * @return array<class-string, ExceptionHandler>
     */
    public function getAllHandlers(): array
    {
        return $this->handlers;
    }

    private function addBuiltInHandlers(): void
    {
        $this->handle(NotFound404Exception::class, NotFound404ExceptionHandler::class);
        $this->handle(MethodNotAllowed405Exception::class, MethodNotAllowed405ExceptionHandler::class);
        $this->handle(InvalidParamValueException::class, InvalidParamValueExceptionHandler::class);
        $this->handle(Throwable::class, FallbackExceptionHandler::class);
    }
}
