<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Data\InvoiceData;
use Ahmedgamal\Zatca\Signing\InvoiceSigner;
use Ahmedgamal\Zatca\Xml\InvoiceBuilder;
use DOMDocument;

/**
 * Structural validation against the official UBL 2.1 schema. The schema is not
 * committed; CI downloads it into tests/Fixtures/ubl before running the suite.
 *
 * Only signed documents are validated: the unsigned intermediate carries an
 * empty ext:UBLExtensions and a deliberately non-base64 QR placeholder.
 */
class SchemaTest extends TestCase
{
    private const SCHEMA = __DIR__.'/Fixtures/ubl/xsd/maindoc/UBL-Invoice-2.1.xsd';

    private string $certificatePem = '';

    private string $privateKeyPem = '';

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_file(self::SCHEMA)) {
            $this->markTestSkipped('UBL 2.1 schema not downloaded. Run the schema step of the CI workflow locally.');
        }

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
        $csr = openssl_csr_new(['commonName' => 'Schema Test'], $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        openssl_x509_export($certificate, $this->certificatePem);
        openssl_pkey_export($key, $this->privateKeyPem);
    }

    public function test_signed_documents_are_valid_ubl_invoices(): void
    {
        $values = $this->fixture();
        $values['invoice']['billing_reference'] = 'INV-2029-0007';
        $simplified = $values;
        $simplified['invoice']['type_name'] = '0200000';
        $builder = new InvoiceBuilder;

        $this->assertSchemaValid('standard', $builder->build(InvoiceData::fromArray($values)));
        $this->assertSchemaValid('simplified', $builder->build(InvoiceData::fromArray($simplified)));
        $this->assertSchemaValid('credit note', $builder->creditNote(InvoiceData::fromArray($values)));
        $this->assertSchemaValid('debit note', $builder->debitNote(InvoiceData::fromArray($values)));
    }

    private function assertSchemaValid(string $document, string $unsignedXml): void
    {
        $signed = (new InvoiceSigner)->sign($unsignedXml, $this->certificatePem, $this->privateKeyPem);

        $dom = new DOMDocument;
        $this->assertTrue($dom->loadXML($signed->xml), $document.': the signed document is not well formed XML.');

        $previous = libxml_use_internal_errors(true);
        $valid = $dom->schemaValidate(self::SCHEMA);
        $errors = array_map(static fn ($error): string => trim($error->message), libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->assertTrue($valid, $document.': '.implode(' | ', $errors));
    }

    private function fixture(): array
    {
        return require __DIR__.'/Fixtures/invoice.php';
    }
}
