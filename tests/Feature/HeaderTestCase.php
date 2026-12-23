<?php

declare(strict_types=1);

namespace GacelaTest\Feature;

use Gacela\Router\RouterInterface;
use PHPUnit\Framework\TestCase;

include_once __DIR__ . '/header.php';

abstract class HeaderTestCase extends TestCase
{
    protected function setUp(): void
    {
        global $testHeaders;

        $testHeaders = null;
    }

    protected function headers(): array
    {
        global $testHeaders;

        return $testHeaders ?? [];
    }

    protected function runRouter(RouterInterface $router): string
    {
        ob_start();
        $router->run();

        return (string)ob_get_clean();
    }
}
