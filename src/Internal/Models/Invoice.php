<?php

/** @internal Adapted from salla/zatca; see THIRD_PARTY_NOTICES.md. */

namespace Ahmedgamal\Zatca\Internal\Models;

final readonly class Invoice
{
    public function __construct(private string $invoice, private string $hash, private string $qrCode) {}

    public function getHash(): string
    {
        return $this->hash;
    }

    public function getInvoice(): string
    {
        return $this->invoice;
    }

    public function getQRCode(): string
    {
        return $this->qrCode;
    }
}
