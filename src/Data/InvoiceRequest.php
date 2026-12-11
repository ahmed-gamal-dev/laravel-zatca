<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Data;

/** Immutable wire payload. Persist the UUID and hash before submission. */
final readonly class InvoiceRequest
{
    public function __construct(
        public string $signedXmlBase64,
        public string $invoiceHash,
        public string $uuid,
    ) {
        $xml = base64_decode($signedXmlBase64, true);
        $hash = base64_decode($invoiceHash, true);
        if ($xml === false || trim($xml) === '' || $hash === false || strlen($hash) !== 32
            || ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $uuid)) {
            throw new \InvalidArgumentException('Invoice XML, SHA-256 hash and UUID must be valid encoded values.');
        }
    }
}
