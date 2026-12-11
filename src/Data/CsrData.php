<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Data;

use InvalidArgumentException;

final readonly class CsrData
{
    public function __construct(
        public string $vatNumber,
        public string $solutionName,
        public string $version,
        public string $serialNumber,
        public string $commonName,
        public string $organizationName,
        public string $organizationalUnitName,
        public string $countryCode,
        public string $registeredAddress,
        public string $businessCategory,
        public bool $standard = true,
        public bool $simplified = true,
    ) {
        foreach (get_object_vars($this) as $value) {
            if (is_string($value) && (trim($value) === '' || preg_match('/[\x00-\x1f\x7f#;=\[\]$\\\\]/', $value))) {
                throw new InvalidArgumentException('CSR fields must be nonempty single-line values without OpenSSL configuration metacharacters.');
            }
        }
        if (! preg_match('/^3\d{13}3$/D', $vatNumber) || ! preg_match('/^[A-Z]{2}$/D', $countryCode) || (! $standard && ! $simplified)) {
            throw new InvalidArgumentException('Invalid CSR VAT identifier, country or invoice capabilities.');
        }
    }
}
