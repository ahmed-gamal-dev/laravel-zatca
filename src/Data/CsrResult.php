<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Data;

final readonly class CsrResult implements \JsonSerializable
{
    public function __construct(public string $csrPem, #[\SensitiveParameter] public string $privateKeyPem) {}

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __serialize(): array
    {
        throw new \LogicException('CSR material cannot be serialized.');
    }

    public function __debugInfo(): array
    {
        return ['csrPem' => '[REDACTED]', 'privateKeyPem' => '[REDACTED]'];
    }
}
