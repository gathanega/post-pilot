<?php

namespace App\Services;

final class PublishResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly int $status = 0,
        public readonly string $body = '',
        public readonly ?string $error = null,
    ) {}

    public static function success(int $status, string $body = ''): self
    {
        return new self(true, $status, $body);
    }

    public static function failure(string $error, int $status = 0, string $body = ''): self
    {
        return new self(false, $status, $body, $error);
    }
}
