<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Xml;

use InvalidArgumentException;

/** @internal Nonnegative decimal strings; ordinary invoices only. */
final class Decimal
{
    public static function amount(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $value)) {
            throw new InvalidArgumentException('Amounts, quantities and rates must be nonnegative decimal strings with at most two decimals.');
        }

        return bcadd($value, '0', 2);
    }

    public static function cents(mixed $value): int
    {
        return (int) bcmul(self::amount($value), '100', 0);
    }

    public static function fromCents(int $value): string
    {
        return bcdiv((string) $value, '100', 2);
    }

    public static function roundedCents(string $value): int
    {
        return (int) bcadd(bcmul($value, '100', 4), '0.5', 0);
    }
}
