<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Signing;

use UnexpectedValueException;

/** @internal Normalize for signing only; never alter the raw Basic Auth token. */
final class CertificateNormalizer
{
    public static function derBase64(#[\SensitiveParameter] string $stored): string
    {
        $candidate = trim($stored);
        for ($layer = 0; $layer < 4; $layer++) {
            $body = preg_replace('/-----[^-]+-----|\s+/', '', $candidate);
            $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split($body, 64, "\n")."-----END CERTIFICATE-----\n";
            if (@openssl_x509_read($pem) !== false) {
                return $body;
            }
            $decoded = base64_decode($body, true);
            if ($decoded === false || $decoded === '') {
                break;
            }
            $candidate = $decoded;
        }
        throw new UnexpectedValueException('Invalid ZATCA signing certificate.');
    }
}
