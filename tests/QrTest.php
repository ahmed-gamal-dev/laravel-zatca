<?php

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Qr\QrCode;
use Ahmedgamal\Zatca\Qr\Tlv;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

class QrTest extends TestCase
{
    public function test_phase_one_matches_an_independent_binary_fixture(): void
    {
        $payload = QrCode::phase1('Fake', 'VAT-FAKE', '2030-01-01T00:00:00Z', '115.00', '15.00');
        $expected = "\x01\x04Fake\x02\x08VAT-FAKE\x03\x142030-01-01T00:00:00Z\x04\x06115.00\x05\x0515.00";

        $this->assertSame($expected, base64_decode($payload, true));
        $this->assertSame([
            1 => 'Fake',
            2 => 'VAT-FAKE',
            3 => '2030-01-01T00:00:00Z',
            4 => '115.00',
            5 => '15.00',
        ], Tlv::decode($payload));
    }

    public function test_arabic_lengths_count_utf8_bytes(): void
    {
        $payload = QrCode::phase1('بائع وهمي', 'VAT-FAKE', '2030-01-01T00:00:00Z', '115', '15');
        $binary = base64_decode($payload, true);

        $this->assertSame(17, ord($binary[1]));
        $this->assertSame("\x01\x11بائع وهمي", substr($binary, 0, 19));
        $this->assertSame('بائع وهمي', Tlv::decode($payload)[1]);
    }

    public function test_money_stays_decimal_text_without_float_conversion(): void
    {
        $fields = Tlv::decode(QrCode::phase1('Fake', 'VAT-FAKE', '2030-01-01T00:00:00Z', '9007199254740993.01', '00015.5'));

        $this->assertSame('9007199254740993.01', $fields[4]);
        $this->assertSame('15.50', $fields[5]);
        $this->assertSame('0.00', Tlv::decode(QrCode::phase1('Fake', 'VAT-FAKE', '2030-01-01T00:00:00Z', '0', '0'))[4]);
    }

    public function test_phase_two_preserves_base64_text_and_binary_fields(): void
    {
        // Runtime-generated dummy bytes exercise transport only; these are not credentials.
        $hash = base64_encode(random_bytes(32));
        $signature = base64_encode(random_bytes(70));
        $publicKey = "\x30".random_bytes(87);
        $certificateSignature = "\x30".random_bytes(69);

        $standard = Tlv::decode(QrCode::phase2('Fake', 'VAT-FAKE', '2030-01-01T00:00:00Z', '115', '15', $hash, $signature, $publicKey));
        $simplified = Tlv::decode(QrCode::phase2('Fake', 'VAT-FAKE', '2030-01-01T00:00:00Z', '115', '15', $hash, $signature, $publicKey, $certificateSignature));

        $this->assertSame(range(1, 8), array_keys($standard));
        $this->assertSame($hash, $standard[6]);
        $this->assertSame($signature, $standard[7]);
        $this->assertSame($publicKey, $standard[8]);
        $this->assertSame(range(1, 9), array_keys($simplified));
        $this->assertSame($certificateSignature, $simplified[9]);
    }

    public function test_single_byte_length_boundary_is_supported(): void
    {
        $fields = [1 => str_repeat('F', 255), 9 => "\x00\xff"];
        $payload = Tlv::encode($fields);

        $this->assertSame(255, ord(base64_decode($payload, true)[1]));
        $this->assertSame($fields, Tlv::decode($payload));
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_tlv_fields_are_rejected(array $fields): void
    {
        $this->expectException(InvalidArgumentException::class);
        Tlv::encode($fields);
    }

    public static function invalidFields(): array
    {
        return [
            'empty' => [[]],
            'zero tag' => [[0 => 'Fake']],
            'negative tag' => [[-1 => 'Fake']],
            'unknown tag' => [[10 => 'Fake']],
            'unordered' => [[2 => 'Fake', 1 => 'Fake']],
            'string tag' => [['seller' => 'Fake']],
            'non-string value' => [[1 => 115]],
            'overflow length' => [[1 => str_repeat('F', 256)]],
            'unicode byte overflow' => [[1 => str_repeat('ع', 128)]],
        ];
    }

    #[DataProvider('malformedPayloads')]
    public function test_malformed_tlv_is_rejected(string $payload): void
    {
        $this->expectException(InvalidArgumentException::class);
        Tlv::decode($payload);
    }

    public static function malformedPayloads(): array
    {
        return [
            'empty' => [''],
            'invalid base64' => ['%%%'],
            'unpadded base64' => [rtrim(base64_encode("\x01\x02FF"), '=')],
            'whitespace in base64' => [base64_encode("\x01\x01F")."\n"],
            'header without length' => [base64_encode("\x01")],
            'truncated value' => [base64_encode("\x01\x04Fa")],
            'duplicate tag' => [base64_encode("\x01\x01F\x01\x01F")],
            'descending tags' => [base64_encode("\x02\x01F\x01\x01F")],
            'zero tag' => [base64_encode("\x00\x01F")],
            'unknown tag' => [base64_encode("\x0a\x01F")],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_invalid_money_is_rejected(string $amount): void
    {
        $this->expectException(InvalidArgumentException::class);
        QrCode::phase1('Fake', 'VAT-FAKE', '2030-01-01T00:00:00Z', $amount, '15');
    }

    public static function invalidAmounts(): array
    {
        return [[''], ['-1.00'], ['1.234'], ['1e3'], ['1,000.00'], ['NaN'], [' 1.00'], ['.50']];
    }

    public function test_empty_invoice_fields_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        QrCode::phase1('', 'VAT-FAKE', '2030-01-01T00:00:00Z', '115', '15');
    }

    #[DataProvider('invalidCryptographicFields')]
    public function test_invalid_phase_two_data_is_rejected(string $hash, string $signature, string $publicKey, ?string $certificateSignature): void
    {
        $this->expectException(InvalidArgumentException::class);
        QrCode::phase2('Fake', 'VAT-FAKE', '2030-01-01T00:00:00Z', '115', '15', $hash, $signature, $publicKey, $certificateSignature);
    }

    public static function invalidCryptographicFields(): array
    {
        $hash = base64_encode(str_repeat('F', 32));
        $signature = base64_encode('FAKE-SIGNATURE');

        return [
            'hash not base64' => ['%%%FAKE', $signature, 'FAKE-KEY', null],
            'wrong hash length' => [base64_encode('FAKE-HASH'), $signature, 'FAKE-KEY', null],
            'signature not base64' => [$hash, '%%%FAKE', 'FAKE-KEY', null],
            'empty signature' => [$hash, '', 'FAKE-KEY', null],
            'empty public key' => [$hash, $signature, '', null],
            'empty supplied certificate signature' => [$hash, $signature, 'FAKE-KEY', ''],
            'public key length overflow' => [$hash, $signature, str_repeat('F', 256), null],
            'signature text length overflow' => [$hash, base64_encode(str_repeat('F', 192)), 'FAKE-KEY', null],
        ];
    }
}
