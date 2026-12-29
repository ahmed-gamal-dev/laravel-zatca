<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Data;

final readonly class SignedInvoice implements \JsonSerializable
{
    public function __construct(
        public string $xml,
        public string $hash,
        public string $qr,
        public string $stamp,
        public string $uuid,
    ) {}

    public function toRequest(): InvoiceRequest
    {
        return new InvoiceRequest(base64_encode($this->xml), $this->hash, $this->uuid);
    }

    public function __debugInfo(): array
    {
        return ['xml' => '[REDACTED]', 'hash' => $this->hash, 'qr' => '[REDACTED]', 'stamp' => '[REDACTED]', 'uuid' => $this->uuid];
    }

    public function jsonSerialize(): array
    {
        return $this->__debugInfo();
    }

    public function __serialize(): array
    {
        throw new \LogicException('Signed invoices cannot be serialized.');
    }
}
