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

        $filtered = array_intersect_key($values, array_flip(['seller', 'buyer', 'invoice', 'chain', 'totals', 'lines']));
        foreach ($filtered['lines'] as $idx => $line) {
            if (is_array($line)) {
                if (! isset($line['tax_reason_code']) && isset($line['tax_exemption_reason_code'])) {
                    $filtered['lines'][$idx]['tax_reason_code'] = $line['tax_exemption_reason_code'];
                }
                if (! isset($line['tax_reason']) && isset($line['tax_exemption_reason'])) {
                    $filtered['lines'][$idx]['tax_reason'] = $line['tax_exemption_reason'];
                }
            }
        }

        return new self($filtered);
    }

    public function toArray(): array
    {
        return $this->values;
    }
}
