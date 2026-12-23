<?php

declare(strict_types=1);

namespace GacelaTest\Feature\Router\Fixtures;

use Gacela\Router\Entities\Request;
use Gacela\Router\UrlGenerator;
use Throwable;

final class FakeUrlGeneratingHandler
{
    public function __construct(
        private readonly UrlGenerator $urlGenerator,
        private readonly Request $request,
    ) {
    }

    public function __invoke(Throwable $throwable): string
    {
        return "{$this->request->path()} not found, try {$this->urlGenerator->generate('home')}";
    }
}
