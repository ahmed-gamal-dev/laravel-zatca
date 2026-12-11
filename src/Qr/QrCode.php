<?php

namespace Ahmedgamal\Zatca\Qr;

use InvalidArgumentException;

/** Builds the QR payload; image rendering and certificate verification are separate concerns. */
final class QrCode
{
    public static function phase1(
        string $seller,
        string $vat,
        string $timestamp,
        string $total,
        string $vatTotal,
    ): string {
        return Tlv::encode(self::invoiceFields($seller, $vat, $timestamp, $total, $vatTotal));
    }

    /**
     * Tags 6 and 7 contain base64 text, not decoded bytes. Tag 8 is binary
     * SubjectPublicKeyInfo DER. Supply binary certificate-signature DER as tag 9
     * for simplified invoices; omit it for standard invoices.
     *
     * Each resulting tag value must fit in the single-byte 255-byte length limit.
     * This method packages cryptographic data; it does not sign or verify it.
     */
    public static function phase2(
        string $seller,
        string $vat,
        string $timestamp,
        string $total,
        string $vatTotal,
        string $invoiceHash,
        string $signature,
        string $publicKey,
        ?string $certificateSignature = null,
    ): string {
        $hash = self::base64Value($invoiceHash, 'Invoice hash');
        if (strlen($hash) !== 32) {
            throw new InvalidArgumentException('The invoice hash must encode a 32-byte SHA-256 digest.');
        }
        self::base64Value($signature, 'Digital signature');
        if ($publicKey === '' || $certificateSignature === '') {
            throw new InvalidArgumentException('Public key and supplied certificate signature must not be empty.');
        }

        $fields = self::invoiceFields($seller, $vat, $timestamp, $total, $vatTotal) + [
            6 => $invoiceHash,
            7 => $signature,
            8 => $publicKey,
        ];
        if ($certificateSignature !== null) {
            $fields[9] = $certificateSignature;
        }

        return Tlv::encode($fields);
    }

    /** @return array<int, string> */
    private static function invoiceFields(string $seller, string $vat, string $timestamp, string $total, string $vatTotal): array
    {
        foreach (['Seller' => $seller, 'VAT identifier' => $vat, 'Timestamp' => $timestamp] as $field => $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException($field.' must not be empty.');
            }
        }

        return [
            1 => $seller,
            2 => $vat,
            3 => $timestamp,
            4 => self::money($total),
            5 => self::money($vatTotal),
        ];
    }

    private static function money(string $value): string
    {
        if (! preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $value)) {
            throw new InvalidArgumentException('QR amounts must be non-negative decimal strings with at most two decimal places.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return (ltrim($whole, '0') ?: '0').'.'.str_pad($fraction, 2, '0');
    }

    private static function base64Value(string $value, string $field): string
    {
        $decoded = base64_decode($value, true);
        if ($decoded === false || $decoded === '' || base64_encode($decoded) !== $value) {
            throw new InvalidArgumentException($field.' must be non-empty canonical base64.');
        }

        return $decoded;
    }
}
