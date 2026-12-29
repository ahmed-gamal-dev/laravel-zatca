<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Data\InvoiceData;
use Ahmedgamal\Zatca\Qr\Tlv;
use Ahmedgamal\Zatca\Signing\InvoiceHash;
use Ahmedgamal\Zatca\Signing\InvoiceSigner;
use Ahmedgamal\Zatca\Xml\InvoiceBuilder;
use DomainException;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;

class SigningTest extends TestCase
{
    public function test_invoice_hash_is_deterministic_and_excludes_signature_and_qr_nodes(): void
    {
        $xml = $this->unsignedXml();
        $hasher = new InvoiceHash;
        $hash = $hasher->calculate($xml);
        $this->assertSame(32, strlen(base64_decode($hash, true)));
        $this->assertSame($hash, $hasher->calculate($xml));

        $excludedChanged = str_replace([
            '<ext:UBLExtensions/>',
            'UNSIGNED_PLACEHOLDER',
            'urn:oasis:names:specification:ubl:dsig:enveloped:xades',
        ], [
            '<ext:UBLExtensions><cbc:Note>FAKE-SIGNATURE-EXTENSION</cbc:Note></ext:UBLExtensions>',
            'FAKE-QR-PAYLOAD',
            'FAKE-SIGNATURE-METHOD',
        ], $xml);
        $this->assertStringContainsString('FAKE-SIGNATURE-EXTENSION', $excludedChanged);
        $this->assertSame($hash, $hasher->calculate($excludedChanged));
        $this->assertNotSame($hash, $hasher->calculate(str_replace('Fake Item &amp; Service', 'Fake Changed Item', $xml)));
    }

    #[DataProvider('invoiceTypes')]
    public function test_runtime_signing_has_a_verifiable_stamp_and_integral_final_xml(string $type, bool $simplified): void
    {
        [$certificate, $privateKey, $publicKeyDer, $certificateSignature] = $this->credentials();
        $xml = $this->unsignedXml($type);
        $signed = (new InvoiceSigner)->sign($xml, $certificate, $privateKey);
        $this->assertSame('00000000-0000-4000-8000-000000000001', $signed->uuid);
        $this->assertSame(32, strlen(base64_decode($signed->hash, true)));
        $this->assertSame(1, openssl_verify(base64_decode($signed->hash, true), base64_decode($signed->stamp, true), $certificate, OPENSSL_ALGO_SHA256));
        $this->assertSame($signed->hash, $this->independentFinalXmlHash($signed->xml));
        $this->assertSame($signed->hash, (new InvoiceHash)->calculate($signed->xml));

        $doc = new DOMDocument;
        $this->assertTrue($doc->loadXML($signed->xml));
        $xp = $this->xpath($doc);
        $this->assertSame(1, $xp->query('//ds:Signature')->length);
        $this->assertSame($signed->stamp, $xp->evaluate('string(//ds:SignatureValue)'));
        $this->assertSame($this->pemBody($certificate), $xp->evaluate('string(//ds:X509Certificate)'));
        $this->assertSame($signed->hash, $xp->evaluate('string(//ds:Reference[@Id="invoiceSignedData"]/ds:DigestValue)'));
        $this->assertSame($signed->qr, $xp->evaluate('string(//cac:AdditionalDocumentReference[cbc:ID="QR"]//cbc:EmbeddedDocumentBinaryObject)'));
        $this->assertStringNotContainsString('UNSIGNED_PLACEHOLDER', $signed->xml);

        $tags = Tlv::decode($signed->qr);
        $this->assertSame('Fake Seller & Sons', $tags[1]);
        $this->assertSame('399999999999993', $tags[2]);
        $this->assertSame('2030-01-01T10:00:00Z', $tags[3]);
        $this->assertSame('207.00', $tags[4]);
        $this->assertSame('27.00', $tags[5]);
        $this->assertSame($signed->hash, $tags[6]);
        $this->assertSame($signed->stamp, $tags[7]);
        $this->assertSame($publicKeyDer, $tags[8]);
        if ($simplified) {
            $this->assertSame($certificateSignature, $tags[9]);
        } else {
            $this->assertArrayNotHasKey(9, $tags);
        }

        $request = $signed->toRequest();
        $this->assertSame($signed->xml, base64_decode($request->signedXmlBase64, true));
        $this->assertSame($signed->hash, $request->invoiceHash);
        $this->assertSame($signed->uuid, $request->uuid);
    }

    public static function invoiceTypes(): array
    {
        return ['standard' => ['0100000', false], 'simplified' => ['0200000', true]];
    }

    public function test_onboarding_certificate_encodings_normalize_to_the_same_invoice_hash(): void
    {
        [$certificate, $privateKey] = $this->credentials();
        $body = $this->pemBody($certificate);
        $xml = $this->unsignedXml();
        $expected = (new InvoiceHash)->calculate($xml);
        foreach ([$body, base64_encode($body), base64_encode($certificate)] as $token) {
            $signed = (new InvoiceSigner)->sign($xml, $token, $privateKey);
            $this->assertSame($expected, $signed->hash);
            $this->assertSame(1, openssl_verify(base64_decode($signed->hash, true), base64_decode($signed->stamp, true), $certificate, OPENSSL_ALGO_SHA256));
        }
    }

    public function test_mismatched_key_pair_is_rejected_without_secret_details(): void
    {
        [$certificate] = $this->credentials();
        [, $differentKey] = $this->credentials();
        try {
            (new InvoiceSigner)->sign($this->unsignedXml(), $certificate, $differentKey);
            $this->fail('Mismatched signing credentials were accepted.');
        } catch (DomainException $error) {
            $this->assertSame('ZATCA invoice signing failed [key_pair].', $error->getMessage());
            $this->assertStringNotContainsString($differentKey, $error->getMessage());
            $this->assertStringNotContainsString($certificate, $error->getMessage());
            $this->assertNull($error->getPrevious());
        }
    }

    public function test_invalid_key_is_rejected_without_echoing_it(): void
    {
        [$certificate] = $this->credentials();
        try {
            (new InvoiceSigner)->sign($this->unsignedXml(), $certificate, 'FAKE-INVALID-PRIVATE-KEY');
            $this->fail('Invalid private key was accepted.');
        } catch (DomainException $error) {
            $this->assertSame('ZATCA invoice signing failed [key_pair].', $error->getMessage());
            $this->assertStringNotContainsString('FAKE-INVALID-PRIVATE-KEY', $error->getMessage());
            $this->assertNull($error->getPrevious());
        }
    }

    public function test_invalid_certificate_is_rejected_without_echoing_it(): void
    {
        try {
            (new InvoiceSigner)->sign($this->unsignedXml(), 'FAKE-INVALID-CERTIFICATE', 'FAKE-INVALID-PRIVATE-KEY');
            $this->fail('Invalid certificate was accepted.');
        } catch (DomainException $error) {
            $this->assertSame('ZATCA invoice signing failed [certificate].', $error->getMessage());
            $this->assertStringNotContainsString('FAKE-INVALID-CERTIFICATE', $error->getMessage());
            $this->assertNull($error->getPrevious());
        }
    }

    #[DataProvider('unsafeXml')]
    public function test_hashing_rejects_malformed_xml_and_external_entity_declarations(string $xml): void
    {
        $this->expectException(DomainException::class);
        (new InvoiceHash)->calculate($xml);
    }

    public static function unsafeXml(): array
    {
        return [
            [''],
            ['<not-an-invoice/>'],
            ['<Invoice>'],
            ['<!DOCTYPE Invoice [<!ENTITY fake SYSTEM "file:///FAKE-DO-NOT-READ">]><Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2">&fake;</Invoice>'],
        ];
    }

    private function unsignedXml(string $type = '0100000'): string
    {
        $values = require __DIR__.'/Fixtures/invoice.php';
        $values['invoice']['type_name'] = $type;

        return (new InvoiceBuilder)->build(InvoiceData::fromArray($values));
    }

    /** All key and certificate material is generated in memory and never written to disk. */
    private function credentials(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
        $this->assertNotFalse($key);
        $csr = openssl_csr_new(['commonName' => 'Fake Local Signing Test', 'organizationName' => 'Fake Test Only', 'countryName' => 'SA'], $key, ['digest_alg' => 'sha256']);
        $this->assertNotFalse($csr);
        $certificate = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        $this->assertNotFalse($certificate);
        $this->assertTrue(openssl_x509_export($certificate, $certificatePem));
        $this->assertTrue(openssl_pkey_export($key, $privateKey));
        $details = openssl_pkey_get_details($key);
        $publicKeyDer = base64_decode($this->pemBody($details['key']), true);

        // Read the X.509 outer sequence independently: tbsCertificate,
        // signatureAlgorithm, signatureValue BIT STRING (one unused-bits byte).
        $der = base64_decode($this->pemBody($certificatePem), true);
        $offset = 0;
        [, $sequence] = $this->derElement($der, $offset);
        $offset = 0;
        $this->derElement($sequence, $offset);
        $this->derElement($sequence, $offset);
        [$tag, $bitString] = $this->derElement($sequence, $offset);
        $this->assertSame(3, $tag);
        $this->assertSame(0, ord($bitString[0]));

        return [$certificatePem, $privateKey, $publicKeyDer, substr($bitString, 1)];
    }

    private function derElement(string $der, int &$offset): array
    {
        $tag = ord($der[$offset++]);
        $length = ord($der[$offset++]);
        if ($length & 0x80) {
            $bytes = $length & 0x7F;
            $length = 0;
            while ($bytes-- > 0) {
                $length = ($length << 8) | ord($der[$offset++]);
            }
        }
        $value = substr($der, $offset, $length);
        $offset += $length;

        return [$tag, $value];
    }

    private function pemBody(string $pem): string
    {
        return preg_replace('/-----[^-]+-----|\s+/', '', $pem);
    }

    /** Independent DOM C14N check of the exact final XML that would be submitted. */
    private function independentFinalXmlHash(string $xml): string
    {
        $doc = new DOMDocument;
        $doc->preserveWhiteSpace = true;
        $this->assertTrue($doc->loadXML($xml));
        $xp = $this->xpath($doc);
        foreach ($xp->query('/i:Invoice/ext:UBLExtensions | /i:Invoice/cac:Signature | /i:Invoice/cac:AdditionalDocumentReference[cbc:ID="QR"]') as $node) {
            $node->parentNode->removeChild($node);
        }

        return base64_encode(hash('sha256', $doc->documentElement->C14N(false, false), true));
    }

    private function xpath(DOMDocument $doc): DOMXPath
    {
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('i', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xp->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xp->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $xp->registerNamespace('ext', 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2');
        $xp->registerNamespace('ds', 'http://www.w3.org/2000/09/xmldsig#');

        return $xp;
    }

    public function test_utf16_doctype_is_rejected_before_hashing(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE Invoice><Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>';
        $utf16 = "\xff\xfe".mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8');
        $this->expectException(DomainException::class);
        (new InvoiceHash)->calculate($utf16);
    }
}
