<?php declare(strict_types=1);

namespace SiAsis\Tests;

final class Response
{
    public function __construct(
        public readonly int $status,
        public readonly string $headers,
        public readonly string $body,
    ) {
    }

    public function isRedirect(): bool
    {
        return $this->status >= 300 && $this->status < 400;
    }

    public function location(): ?string
    {
        return preg_match('/^Location:\s*(\S+)/mi', $this->headers, $m) ? $m[1] : null;
    }
}
