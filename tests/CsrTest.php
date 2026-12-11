<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Data\CsrData;
use Ahmedgamal\Zatca\Onboarding\CsrGenerator;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class CsrTest extends TestCase
{
    private function data(): CsrData
    {
        return new CsrData('399999999999993', 'FakeSolution', '0.0-test', 'FAKE-EGS-001', 'Fake Device',
            'Fake Seller', 'Fake Branch', 'SA', 'Fake Address', 'Fake Category');
    }

    #[DataProvider('environments')]
    public function test_csr_uses_expected_template_and_a_disposable_secp256k1_key(string $environment, string $template): void
    {
        $result = (new CsrGenerator)->generate($this->data(), $environment);
        $body = preg_replace('/-----[^-]+-----|\s+/', '', $result->csrPem);
        self::assertStringContainsString($template, base64_decode($body, true));
        self::assertSame('Fake Device', openssl_csr_get_subject($result->csrPem)['CN']);
        $private = openssl_pkey_get_private($result->privateKeyPem);
        self::assertSame('secp256k1', openssl_pkey_get_details($private)['ec']['curve_name']);
        self::assertSame(openssl_pkey_get_details($private)['key'], openssl_pkey_get_details(openssl_csr_get_public_key($result->csrPem))['key']);
        self::assertStringNotContainsString('PRIVATE KEY', print_r($result, true));
        $regenerated = (new CsrGenerator)->generate($this->data(), $environment, $result->privateKeyPem);
        self::assertSame(openssl_pkey_get_details(openssl_csr_get_public_key($result->csrPem))['key'], openssl_pkey_get_details(openssl_csr_get_public_key($regenerated->csrPem))['key']);
    }

    public static function environments(): array
    {
        return [
            ['sandbox', 'TSTZATCA-Code-Signing'],
            ['simulation', 'PREZATCA-Code-Signing'],
            ['production', 'ZATCA-Code-Signing'],
        ];
    }

    public function test_invalid_existing_key_has_a_fixed_error_without_echoing_it(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('ZATCA CSR generation failed.');
        (new CsrGenerator)->generate($this->data(), 'sandbox', 'FAKE-SENSITIVE-INVALID-KEY');
    }

    public function test_openssl_config_injection_is_rejected_before_generation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CsrData('399999999999993', "Fake\n[extra]", 'test', 'FAKE', 'Fake', 'Fake', 'Fake', 'SA', 'Fake', 'Fake');
    }
}
