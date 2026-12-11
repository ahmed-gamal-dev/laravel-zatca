<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Data;

/** Caller-owned, in-memory CSID authentication material. */
final readonly class Credentials implements \JsonSerializable
{
    public function __construct(
        #[\SensitiveParameter] private string $rawToken,
        #[\SensitiveParameter] private string $secret,
    ) {
        if (trim($rawToken) === '' || trim($secret) === '' || str_contains($rawToken, ':')) {
            throw new \InvalidArgumentException('A raw binarySecurityToken and secret are required.');
        }
    }

    public function rawToken(): string
    {
        return $this->rawToken;
    }

    public function secret(): string
    {
        return $this->secret;
    }

    public function __debugInfo(): array
    {
        return ['redacted' => true];
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __serialize(): array
    {
        throw new \LogicException('CSID credentials cannot be serialized.');
    }
}
