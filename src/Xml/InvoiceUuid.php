<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Xml;

use Illuminate\Support\Str;

final class InvoiceUuid
{
    public static function generate(): string
    {
        return (string) Str::uuid();
    }
}
