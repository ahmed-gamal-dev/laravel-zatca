<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Xml;

use InvalidArgumentException;

/** A value only. Allocate counters and advance hashes atomically in the consumer. */
final readonly class InvoiceChain
{
    public const FIRST_PREVIOUS_HASH = 'NWZlY2ViNjZmZmM4NmYzOGQ5NTI3ODZjNmQ2OTZjNzljMmRiYzIzOWRkNGU5MWI0NjcyOWQ3M2EyN2ZiNTdlOQ==';

    public function __construct(public int $counter, public string $previousHash)
    {
        $bytes = base64_decode($previousHash, true);
        if ($counter < 1 || $bytes === false || base64_encode($bytes) !== $previousHash
            || ($previousHash !== self::FIRST_PREVIOUS_HASH && strlen($bytes) !== 32)) {
            throw new InvalidArgumentException('A positive counter and previous base64 SHA-256 hash are required.');
        }
        if ($counter === 1 && $previousHash !== self::FIRST_PREVIOUS_HASH) {
            throw new InvalidArgumentException('The first invoice requires the documented initial PIH.');
        }
        if ($counter > 1 && $previousHash === self::FIRST_PREVIOUS_HASH) {
            throw new InvalidArgumentException('Later invoices require the preceding invoice hash.');
        }
    }

    public static function first(): self
    {
        return new self(1, self::FIRST_PREVIOUS_HASH);
    }

    public function toArray(): array
    {
        return ['icv' => $this->counter, 'previous_hash' => $this->previousHash];
    }
}
