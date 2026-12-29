<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Support;

use Ahmedgamal\Zatca\Data\InvoiceData;
use Ahmedgamal\Zatca\Qr\Tlv;
use Ahmedgamal\Zatca\Signing\InvoiceHash;
use Ahmedgamal\Zatca\Signing\InvoiceSigner;
use Ahmedgamal\Zatca\Xml\InvoiceBuilder;
use Ahmedgamal\Zatca\Xml\InvoiceChain;
use Ahmedgamal\Zatca\Xml\InvoiceUuid;
use Ahmedgamal\Zatca\Xml\InvoiceValidator;
use InvalidArgumentException;
use RuntimeException;

final class CertificateStore
{
    public function __construct(private readonly string $basePath) {}

    public function envDir(string $environment): string
    {
        if (! in_array($environment, ['sandbox', 'simulation', 'production'], true)) {
            throw new InvalidArgumentException("Unsupported ZATCA environment [{$environment}].");
        }

        return rtrim($this->basePath, '/').'/'.$environment;
    }

    /**
     * Inspect certificate readiness without returning any private key or secret bytes.
     *
     * @return array<string, mixed>
     */
    public function inspect(string $environment): array
    {
        $dir = $this->envDir($environment);
        $certPath = ($environment === 'sandbox' && is_file($dir.'/compliance_certificate.pem'))
            ? $dir.'/compliance_certificate.pem'
            : $dir.'/certificate.pem';
        $keyPath = $dir.'/private.pem';
        $tokenPath = $dir.'/binary_security_token.txt';
        $secretPath = $dir.'/secret.txt';

        $info = [
            'environment' => $environment,
            'ready' => false,
            'has_cert' => is_file($certPath),
            'has_key' => is_file($keyPath),
            'has_token' => is_file($tokenPath),
            'has_secret' => is_file($secretPath),
            'key_matches_cert' => false,
            'cn' => null,
            'serial' => null,
            'valid_from' => null,
            'valid_to' => null,
            'token_len' => is_file($tokenPath) ? strlen(trim((string) file_get_contents($tokenPath))) : 0,
            'secret_len' => is_file($secretPath) ? strlen(trim((string) file_get_contents($secretPath))) : 0,
        ];

        if ($info['has_cert']) {
            $pem = (string) file_get_contents($certPath);
            $parsed = @openssl_x509_parse($pem);
            if (is_array($parsed)) {
                $info['cn'] = $parsed['subject']['CN'] ?? null;
                $info['serial'] = $parsed['serialNumberHex'] ?? ($parsed['serialNumber'] ?? null);
                $info['valid_from'] = isset($parsed['validFrom_time_t']) ? gmdate('Y-m-d', $parsed['validFrom_time_t']) : null;
                $info['valid_to'] = isset($parsed['validTo_time_t']) ? gmdate('Y-m-d', $parsed['validTo_time_t']) : null;
            }
            if ($info['has_key']) {
                $info['key_matches_cert'] = @openssl_x509_check_private_key($pem, (string) file_get_contents($keyPath)) === true;
            }
        }

        $info['ready'] = $info['has_cert']
            && $info['has_key']
            && $info['has_token']
            && $info['has_secret']
            && $info['key_matches_cert'];

        return $info;
    }

    public function saveCredentials(
        string $environment,
        string $csrPem,
        string $privateKeyPem,
        string $certificatePem,
        string $rawToken,
        string $secret,
        ?string $complianceCertificatePem = null,
    ): void {
        $dir = $this->envDir($environment);
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        file_put_contents($dir.'/certificate.csr', $csrPem);
        file_put_contents($dir.'/private.pem', $privateKeyPem);
        @chmod($dir.'/private.pem', 0600);
        file_put_contents($dir.'/certificate.pem', $certificatePem);
        file_put_contents($dir.'/binary_security_token.txt', $rawToken);
        file_put_contents($dir.'/secret.txt', $secret);
        @chmod($dir.'/secret.txt', 0600);

        if ($complianceCertificatePem !== null) {
            file_put_contents($dir.'/compliance_certificate.pem', $complianceCertificatePem);
        }
    }

    /**
     * Run a strictly local cryptographic signing & QR preflight without any network call.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function preflightLocal(string $environment, array $settings): array
    {
        $info = $this->inspect($environment);
        if (! $info['ready']) {
            throw new RuntimeException("ZATCA {$environment} certificate and private key are not ready.");
        }

        $dir = $this->envDir($environment);
        $certPath = ($environment === 'sandbox' && is_file($dir.'/compliance_certificate.pem'))
            ? $dir.'/compliance_certificate.pem'
            : $dir.'/certificate.pem';
        $certPem = (string) file_get_contents($certPath);
        $keyPem = (string) file_get_contents($dir.'/private.pem');

        $today = gmdate('Y-m-d');
        $payload = [
            'seller' => [
                'name' => (string) ($settings['org_name'] ?: 'Preflight Seller'),
                'vat_number' => (string) ($settings['vat_number'] ?: '399999999900003'),
                'registration_number' => (string) ($settings['cr_number'] ?: '1010010000'),
                'street_name' => (string) ($settings['street'] ?: 'King Fahd Road'),
                'building_number' => (string) ($settings['building_no'] ?: '1234'),
                'district' => (string) ($settings['district'] ?: 'Al-Olaya'),
                'city' => (string) ($settings['city'] ?: 'Riyadh'),
                'postal_code' => (string) ($settings['postal_code'] ?: '12345'),
                'country_code' => (string) ($settings['country_code'] ?: 'SA'),
            ],
            'buyer' => ['name' => 'Local Preflight Customer'],
            'invoice' => [
                'number' => 'PREFLIGHT-'.gmdate('His'),
                'uuid' => InvoiceUuid::generate(),
                'issue_date' => $today,
                'issue_time' => gmdate('H:i:s').'Z',
                'supply_date' => $today,
                'type_code' => '388',
                'type_name' => '0200000',
                'currency_code' => 'SAR',
                'payment_means_code' => (string) ($settings['default_payment_means'] ?: '30'),
            ],
            'chain' => ['icv' => 1, 'previous_hash' => InvoiceChain::FIRST_PREVIOUS_HASH],
            'totals' => ['subtotal' => '100.00', 'discount_amount' => '0.00', 'tax_amount' => '15.00', 'total_amount' => '115.00'],
            'lines' => [[
                'name' => 'Local Signing Preflight Item',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'discount_amount' => '0.00',
                'tax_percentage' => '15.00',
                'tax_amount' => '15.00',
                'line_total' => '100.00',
                'tax_category' => 'S',
            ]],
        ];

        $data = InvoiceData::fromArray($payload);
        (new InvoiceValidator)->validate($data);
        $xml = (new InvoiceBuilder)->build($data);
        $hash = (new InvoiceHash)->calculate($xml);
        $signed = (new InvoiceSigner)->sign($xml, $certPem, $keyPem);
        $tags = Tlv::decode($signed->qr);

        $pub = openssl_pkey_get_public($certPem);
        $signatureValid = $pub !== false
            && openssl_verify(base64_decode($signed->hash, true), base64_decode($signed->stamp, true), $pub, OPENSSL_ALGO_SHA256) === 1;

        return [
            'ok' => $signatureValid && count($tags) === 9 && $hash === $signed->hash,
            'environment' => $environment,
            'uuid' => $signed->uuid,
            'hash_matches' => $hash === $signed->hash,
            'signature_valid' => $signatureValid,
            'tlv_tag_count' => count($tags),
            'submitted_to_zatca' => false,
        ];
    }
}
