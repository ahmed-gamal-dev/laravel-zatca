<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Data;

use InvalidArgumentException;

/** Explicit normalized values; no model lookup, inferred tax treatment or persistence. */
final readonly class InvoiceData
{
    private function __construct(private array $values) {}

    public static function fromArray(array $values): self
    {
        foreach (['seller', 'buyer', 'invoice', 'chain', 'totals', 'lines'] as $key) {
            if (! isset($values[$key]) || ! is_array($values[$key])) {
                throw new InvalidArgumentException('Missing invoice section: '.$key);
            }
        }

        return new self(array_intersect_key($values, array_flip(['seller', 'buyer', 'invoice', 'chain', 'totals', 'lines'])));
    }

    public function toArray(): array
    {
        return $this->values;
    }
}
