<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca;

use InvalidArgumentException;

final readonly class ZatcaConfig
{
    public function __construct(private array $values) {}

    public function environment(): string
    {
        $environment = $this->values['environment'] ?? null;
        if (! in_array($environment, ['sandbox', 'simulation', 'production'], true)) {
            throw new InvalidArgumentException('Unknown ZATCA environment.');
        }

        return $environment;
    }

    public function endpoint(string $operation): string
    {
        $environment = $this->environment();
        if (($this->values['api_enabled'] ?? false) !== true) {
            throw new InvalidArgumentException('ZATCA API is disabled.');
        }
        if ($environment === 'production' && ($this->values['production_enabled'] ?? false) !== true) {
            throw new InvalidArgumentException('ZATCA production is disabled.');
        }
        if (! in_array($operation, ['compliance_csid', 'compliance_invoices', 'production_csid', 'clearance', 'reporting'], true)) {
            throw new InvalidArgumentException('Unknown ZATCA operation.');
        }
        $base = $this->values['environments'][$environment]['base_url'] ?? '';
        $path = $this->values['paths'][$operation] ?? '';
        if (! is_string($base) || ! is_string($path)) {
            throw new InvalidArgumentException('Invalid ZATCA endpoint configuration.');
        }
        $parts = parse_url($base);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || preg_match('/[\x00-\x20\x7f]/', $base) || ! str_starts_with($path, '/') || str_starts_with($path, '//')
            || preg_match('/[\x00-\x20\x7f?#\\\\]/', $path) || str_contains($path, '..')) {
            throw new InvalidArgumentException('Configure a HTTPS ZATCA base URL and a relative endpoint path.');
        }

        return rtrim($base, '/').$path;
    }

    public function timeout(): int
    {
        return $this->positiveInt('http_timeout', 30);
    }

    public function connectTimeout(): int
    {
        return $this->positiveInt('connect_timeout', 10);
    }

    private function positiveInt(string $key, int $default): int
    {
        $value = $this->values[$key] ?? $default;
        if (! is_int($value) || $value < 1 || $value > 300) {
            throw new InvalidArgumentException('ZATCA timeouts must be integers from 1 to 300 seconds.');
        }

        return $value;
    }
}
