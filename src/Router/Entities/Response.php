<?php

declare(strict_types=1);

namespace Gacela\Router\Entities;

use Override;
use Stringable;

class Response implements Stringable
{
    /**
     * @param list<string> $headers
     * @param int|null $status null leaves the status as it is, 200 unless something set another
     */
    public function __construct(
        private string $content,
        private array $headers = [],
        private ?int $status = null,
    ) {
    }

    #[Override]
    public function __toString(): string
    {
        foreach ($this->headers as $header) {
            header($header);
        }

        // Last, because PHP turns a 'Location' header into a 302.
        if ($this->status !== null) {
            http_response_code($this->status);
        }

        return $this->content;
    }
}
