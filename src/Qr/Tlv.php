<?php

namespace Ahmedgamal\Zatca\Qr;

use InvalidArgumentException;

/** A base64 envelope around the single-byte ZATCA TLV representation. */
final class Tlv
{
    /** @param array<int, string> $fields */
    public static function encode(array $fields): string
    {
        if ($fields === []) {
            throw new InvalidArgumentException('At least one TLV field is required.');
        }

        $binary = '';
        $previous = 0;
        foreach ($fields as $tag => $value) {
            if (! is_int($tag) || $tag <= $previous || $tag > 9) {
                throw new InvalidArgumentException('TLV tags must be unique integers from 1 to 9 in ascending order.');
            }
            if (! is_string($value) || strlen($value) > 255) {
                throw new InvalidArgumentException('A TLV value must be a string of at most 255 bytes.');
            }

            $binary .= chr($tag).chr(strlen($value)).$value;
            $previous = $tag;
        }

        return base64_encode($binary);
    }

    /** @return array<int, string> */
    public static function decode(string $payload): array
    {
        $binary = base64_decode($payload, true);
        if ($binary === false || $binary === '' || base64_encode($binary) !== $payload) {
            throw new InvalidArgumentException('The QR payload must be non-empty canonical base64.');
        }

        $fields = [];
        $previous = 0;
        $size = strlen($binary);
        for ($offset = 0; $offset < $size;) {
            if ($size - $offset < 2) {
                throw new InvalidArgumentException('The TLV payload contains a truncated field header.');
            }

            $tag = ord($binary[$offset]);
            $length = ord($binary[$offset + 1]);
            if ($tag <= $previous || $tag > 9) {
                throw new InvalidArgumentException('TLV tags must be unique integers from 1 to 9 in ascending order.');
            }
            $offset += 2;
            if ($size - $offset < $length) {
                throw new InvalidArgumentException('The TLV payload contains a truncated field value.');
            }

            $fields[$tag] = substr($binary, $offset, $length);
            $previous = $tag;
            $offset += $length;
        }

        return $fields;
    }
}
