<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Data;

final readonly class ValidationMessage
{
    public function __construct(
        public string $severity,
        public ?string $category,
        public ?string $code,
        public string $message,
    ) {}
}
