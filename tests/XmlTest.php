<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Data\InvoiceData;
use Ahmedgamal\Zatca\Xml\InvoiceBuilder;
use Ahmedgamal\Zatca\Xml\InvoiceChain;
use Ahmedgamal\Zatca\Xml\InvoiceUuid;
use Ahmedgamal\Zatca\Xml\InvoiceValidator;
use DomainException;
use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

class XmlTest extends TestCase
{
    public function test_standard_xml_preserves_ubl_structure_amounts_chain_and_escaped_text(): void
    {
        $values = $this->fixture();
        $data = InvoiceData::fromArray($values);
        (new InvoiceValidator)->validate($data);
        $xml = (new InvoiceBuilder)->build($data);
        $xp = $this->xpath($xml);

        foreach ([
            '/i:Invoice/cbc:ProfileID' => 'reporting:1.0',
            '/i:Invoice/cbc:ID' => 'FAKE-INVOICE-0001',
            '/i:Invoice/cbc:UUID' => '00000000-0000-4000-8000-000000000001',
            '/i:Invoice/cbc:IssueDate' => '2030-01-01',
            '/i:Invoice/cbc:IssueTime' => '10:00:00Z',
            '/i:Invoice/cbc:InvoiceTypeCode' => '388',
            '/i:Invoice/cbc:InvoiceTypeCode/@name' => '0100000',
            '/i:Invoice/cbc:DocumentCurrencyCode' => 'SAR',
            '/i:Invoice/cbc:TaxCurrencyCode' => 'SAR',
            '//cac:AccountingSupplierParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName' => 'Fake Seller & Sons',
            '//cac:AccountingSupplierParty/cac:Party/cac:PartyIdentification/cbc:ID[@schemeID="CRN"]' => '1010123456',
            '//cac:AccountingSupplierParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID' => '399999999999993',
            '//cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cbc:StreetName' => 'Fake Seller Street',
            '//cac:AccountingSupplierParty/cac:Party/cac:PostalAddress/cac:Country/cbc:IdentificationCode' => 'SA',
            '//cac:AccountingCustomerParty/cac:Party/cac:PartyLegalEntity/cbc:RegistrationName' => 'Fake Buyer <Example>',
            '//cac:AccountingCustomerParty/cac:Party/cac:PartyTaxScheme/cbc:CompanyID' => '300000000000003',
            '//cac:AdditionalDocumentReference[cbc:ID="ICV"]/cbc:UUID' => '1',
            '//cac:AdditionalDocumentReference[cbc:ID="PIH"]/cac:Attachment/cbc:EmbeddedDocumentBinaryObject' => $values['chain']['previous_hash'],
            '//cac:AdditionalDocumentReference[cbc:ID="QR"]/cac:Attachment/cbc:EmbeddedDocumentBinaryObject' => 'UNSIGNED_PLACEHOLDER',
            '//cac:Delivery/cbc:ActualDeliveryDate' => '2030-01-01',
            '/i:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxableAmount' => '180.00',
            '/i:Invoice/cac:TaxTotal/cac:TaxSubtotal/cbc:TaxAmount' => '27.00',
            '/i:Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:ID' => 'S',
            '/i:Invoice/cac:TaxTotal/cac:TaxSubtotal/cac:TaxCategory/cbc:Percent' => '15.00',
            '//cac:InvoiceLine/cbc:InvoicedQuantity' => '2.00',
            '//cac:InvoiceLine/cbc:InvoicedQuantity/@unitCode' => 'PCE',
            '//cac:InvoiceLine/cbc:LineExtensionAmount' => '180.00',
            '//cac:InvoiceLine/cac:TaxTotal/cbc:RoundingAmount' => '207.00',
            '//cac:InvoiceLine/cac:AllowanceCharge/cbc:Amount' => '20.00',
            '//cac:InvoiceLine/cac:AllowanceCharge/cbc:ChargeIndicator' => 'false',
            '//cac:InvoiceLine/cac:Item/cbc:Name' => 'Fake Item & Service',
            '//cac:InvoiceLine/cac:Item/cac:ClassifiedTaxCategory/cbc:ID' => 'S',
            '//cac:InvoiceLine/cac:Price/cbc:PriceAmount' => '100.00',
            '//cac:LegalMonetaryTotal/cbc:LineExtensionAmount' => '180.00',
            '//cac:LegalMonetaryTotal/cbc:TaxExclusiveAmount' => '180.00',
            '//cac:LegalMonetaryTotal/cbc:TaxInclusiveAmount' => '207.00',
            '//cac:LegalMonetaryTotal/cbc:PayableAmount' => '207.00',
            '//cac:LegalMonetaryTotal/cbc:AllowanceTotalAmount' => '0.00',
        ] as $path => $expected) {
            $this->assertSame($expected, $xp->evaluate('string('.$path.')'), $path);
        }

        $this->assertSame(1, $xp->query('/i:Invoice/ext:UBLExtensions')->length);
        $this->assertSame(1, $xp->query('/i:Invoice/cac:Signature')->length);
        $this->assertSame(1, $xp->query('/i:Invoice/cac:TaxTotal[cac:TaxSubtotal]')->length);
        $this->assertSame('27.00', $xp->evaluate('string(/i:Invoice/cac:TaxTotal[1]/cbc:TaxAmount)'));
        $this->assertSame(0, $xp->query('//*[@currencyID and @currencyID!="SAR"]')->length);
        $this->assertStringContainsString('Fake Seller &amp; Sons', $xml);
        $this->assertStringContainsString('Fake Buyer &lt;Example&gt;', $xml);
        $this->assertSame($values, $data->toArray());
    }

    public function test_simplified_xml_allows_an_anonymous_buyer_and_preserves_explicit_type(): void
    {
        $values = $this->fixture();
        $values['invoice']['type_name'] = '0200000';
        $values['buyer'] = [];
        $xp = $this->xpath((new InvoiceBuilder)->build(InvoiceData::fromArray($values)));

        $this->assertSame('0200000', $xp->evaluate('string(/i:Invoice/cbc:InvoiceTypeCode/@name)'));
        $this->assertSame(0, $xp->query('//cac:AccountingCustomerParty//cac:PartyTaxScheme')->length);
        $this->assertSame('207.00', $xp->evaluate('string(//cac:LegalMonetaryTotal/cbc:PayableAmount)'));
    }

    public function test_explicit_outside_scope_lines_and_standard_vat_have_separate_breakdowns(): void
    {
        $values = $this->fixture();
        $values['totals'] = ['subtotal' => '150.00', 'discount_amount' => '0.00', 'tax_amount' => '7.50', 'total_amount' => '157.50'];
        $values['lines'] = [
            ['name' => 'Fake Outside Scope Item', 'quantity' => '1.00', 'unit_price' => '100.00', 'discount_amount' => '0.00', 'tax_percentage' => '0.00', 'tax_amount' => '0.00', 'line_total' => '100.00', 'tax_category' => 'O', 'tax_reason_code' => 'VATEX-SA-OOS', 'tax_reason' => 'Fake taxpayer declared reason'],
            ['name' => 'Fake Standard Item', 'quantity' => '1.00', 'unit_price' => '50.00', 'discount_amount' => '0.00', 'tax_percentage' => '15.00', 'tax_amount' => '7.50', 'line_total' => '50.00', 'tax_category' => 'S'],
        ];
        $xp = $this->xpath((new InvoiceBuilder)->build(InvoiceData::fromArray($values)));

        $this->assertSame(2, $xp->query('//cac:TaxSubtotal')->length);
        $this->assertSame('0.00', $xp->evaluate('string(//cac:TaxCategory[cbc:ID="O"]/cbc:Percent)'));
        $this->assertSame('VATEX-SA-OOS', $xp->evaluate('string(//cac:TaxCategory[cbc:ID="O"]/cbc:TaxExemptionReasonCode)'));
        $this->assertSame('Fake taxpayer declared reason', $xp->evaluate('string(//cac:TaxCategory[cbc:ID="O"]/cbc:TaxExemptionReason)'));
        $this->assertSame('157.50', $xp->evaluate('string(//cac:LegalMonetaryTotal/cbc:PayableAmount)'));
    }

    #[DataProvider('invalidInvoiceValues')]
    public function test_invalid_invoice_data_is_rejected_without_mutating_the_input(string $path, mixed $value, string $exception): void
    {
        $values = $this->fixture();
        $target = &$values;
        foreach (explode('.', $path) as $part) {
            $target = &$target[$part];
        }
        $target = $value;
        unset($target);
        $before = $values;
        try {
            (new InvoiceBuilder)->build(InvoiceData::fromArray($values));
            $this->fail('Invalid invoice data was accepted.');
        } catch (DomainException|InvalidArgumentException $error) {
            $this->assertInstanceOf($exception, $error);
            $this->assertSame($before, $values);
        }
    }

    public static function invalidInvoiceValues(): array
    {
        return [
            'inconsistent gross total' => ['totals.total_amount', '230.00', DomainException::class],
            'unit price disagrees with line' => ['lines.0.unit_price', '110.00', DomainException::class],
            'VAT group differs by one cent' => ['lines.0.tax_amount', '26.99', DomainException::class],
            'zero VAT needs explicit treatment' => ['lines.0.tax_percentage', '0.00', DomainException::class],
            'outside scope needs a reason' => ['lines.0.tax_category', 'O', DomainException::class],
            'unsupported tax category' => ['lines.0.tax_category', 'E', DomainException::class],
            'float amount' => ['lines.0.unit_price', 100.0, InvalidArgumentException::class],
            'too many decimal places' => ['lines.0.unit_price', '100.001', InvalidArgumentException::class],
            'zero quantity' => ['lines.0.quantity', '0.00', DomainException::class],
            'foreign currency' => ['invoice.currency_code', 'USD', DomainException::class],
            'non-UTC time' => ['invoice.issue_time', '10:00:00', DomainException::class],
            'invalid calendar date' => ['invoice.issue_date', '2030-02-30', DomainException::class],
            'unsupported note type' => ['invoice.type_code', '381', DomainException::class],
            'missing stable UUID' => ['invoice.uuid', 'FAKE-UUID', DomainException::class],
            'missing seller CRN' => ['seller.registration_number', '', InvalidArgumentException::class],
            'missing seller address' => ['seller.street_name', '', InvalidArgumentException::class],
            'missing standard buyer VAT' => ['buyer.vat_number', '', InvalidArgumentException::class],
            'invalid UTF-8' => ['seller.name', "\xff", InvalidArgumentException::class],
            'illegal XML control' => ['seller.name', "Fake\x01Seller", InvalidArgumentException::class],
            'missing lines' => ['lines', [], DomainException::class],
            'host tax snapshot' => ['invoice.tax_breakdown', ['fake' => 'snapshot'], DomainException::class],
        ];
    }

    public function test_category_rounding_is_checked_even_when_lines_and_headers_reconcile(): void
    {
        $values = $this->fixture();
        $values['totals'] = ['subtotal' => '0.06', 'discount_amount' => '0.00', 'tax_amount' => '0.00', 'total_amount' => '0.06'];
        $values['lines'] = array_fill(0, 2, ['name' => 'Fake Small Item', 'quantity' => '1.00', 'unit_price' => '0.03', 'discount_amount' => '0.00', 'tax_percentage' => '15.00', 'tax_amount' => '0.00', 'line_total' => '0.03']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('breakdown');
        (new InvoiceValidator)->validate(InvoiceData::fromArray($values));
    }

    public function test_header_subtotal_and_discount_must_match_line_aggregates(): void
    {
        $values = $this->fixture();
        // Net/tax/gross still reconcile, but these extra offsetting amounts are
        // not represented by any actual line price or allowance.
        $values['totals']['subtotal'] = '300.00';
        $values['totals']['discount_amount'] = '120.00';
        $before = $values;
        try {
            (new InvoiceBuilder)->build(InvoiceData::fromArray($values));
            $this->fail('An unrepresented header discount was accepted.');
        } catch (DomainException $error) {
            $this->assertSame($before, $values);
            $this->assertNotSame('', $error->getMessage());
        }
    }

    public function test_invalid_optional_supply_date_is_rejected(): void
    {
        $values = $this->fixture();
        $values['invoice']['supply_date'] = '2030-02-30';
        $this->expectException(DomainException::class);
        (new InvoiceBuilder)->build(InvoiceData::fromArray($values));
    }

    #[DataProvider('invalidOptionalText')]
    public function test_optional_text_is_validated_even_for_a_simplified_buyer(string $section, string $field, mixed $value): void
    {
        $values = $this->fixture();
        $values['invoice']['type_name'] = '0200000';
        $values[$section][$field] = $value;
        $this->expectException(InvalidArgumentException::class);
        (new InvoiceBuilder)->build(InvoiceData::fromArray($values));
    }

    public static function invalidOptionalText(): array
    {
        return [
            ['seller', 'additional_number', ['FAKE-INVALID-TEXT']],
            ['buyer', 'name', ['FAKE-INVALID-TEXT']],
            ['buyer', 'street_name', "Fake\x01Street"],
            ['buyer', 'name', "Fake\xffBuyer"],
        ];
    }

    public function test_chain_and_uuid_values_are_explicit_and_not_persisted(): void
    {
        $first = InvoiceChain::first();
        $this->assertSame(['icv' => 1, 'previous_hash' => base64_encode(hash('sha256', '0'))], $first->toArray());
        $previousHash = base64_encode(hash('sha256', 'FAKE-PREVIOUS-INVOICE', true));
        $later = new InvoiceChain(2, $previousHash);
        $values = $this->fixture();
        $values['chain'] = $later->toArray();
        $xp = $this->xpath((new InvoiceBuilder)->build(InvoiceData::fromArray($values)));
        $this->assertSame('2', $xp->evaluate('string(//cac:AdditionalDocumentReference[cbc:ID="ICV"]/cbc:UUID)'));
        $this->assertSame($previousHash, $xp->evaluate('string(//cac:AdditionalDocumentReference[cbc:ID="PIH"]//cbc:EmbeddedDocumentBinaryObject)'));
        $uuid = InvoiceUuid::generate();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
        $this->assertNotSame($uuid, InvoiceUuid::generate());
    }

    #[DataProvider('invalidChains')]
    public function test_invalid_chains_are_rejected(int $counter, string $hash): void
    {
        $this->expectException(InvalidArgumentException::class);
        new InvoiceChain($counter, $hash);
    }

    public static function invalidChains(): array
    {
        return [
            [0, InvoiceChain::FIRST_PREVIOUS_HASH],
            [1, base64_encode(str_repeat('F', 32))],
            [2, InvoiceChain::FIRST_PREVIOUS_HASH],
            [2, '%%%FAKE'],
            [2, base64_encode('FAKE-SHORT-HASH')],
        ];
    }

    private function fixture(): array
    {
        return require __DIR__.'/Fixtures/invoice.php';
    }

    private function xpath(string $xml): DOMXPath
    {
        $doc = new DOMDocument;
        $this->assertTrue($doc->loadXML($xml));
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('i', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
        $xp->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xp->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
        $xp->registerNamespace('ext', 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2');

        return $xp;
    }

    public function test_credit_note_emits_ksa10_instruction_note_by_default_and_custom(): void
    {
        $fixture = require __DIR__.'/Fixtures/invoice.php';
        $fixture['invoice']['type_code'] = '381';
        $fixture['invoice']['billing_reference'] = 'INV-2026-0001';

        $xmlDefault = (new \Ahmedgamal\Zatca\Xml\InvoiceBuilder())->creditNote(\Ahmedgamal\Zatca\Data\InvoiceData::fromArray($fixture));
        $this->assertStringContainsString('<cbc:InstructionNote>Credit/Debit note adjustment</cbc:InstructionNote>', $xmlDefault);

        $fixture['invoice']['instruction_note'] = 'Customer returned damaged item';
        $xmlCustom = (new \Ahmedgamal\Zatca\Xml\InvoiceBuilder())->creditNote(\Ahmedgamal\Zatca\Data\InvoiceData::fromArray($fixture));
        $this->assertStringContainsString('<cbc:InstructionNote>Customer returned damaged item</cbc:InstructionNote>', $xmlCustom);
    }

    public function test_invoice_data_normalizes_tax_exemption_reason_aliases_for_outside_scope_lines(): void
    {
        $fixture = require __DIR__.'/Fixtures/invoice.php';
        $fixture['lines'] = [[
            'name' => 'Agricultural Item',
            'quantity' => '1.00',
            'unit_price' => '120.00',
            'discount_amount' => '0.00',
            'tax_percentage' => '0.00',
            'tax_amount' => '0.00',
            'line_total' => '120.00',
            'tax_category' => 'O',
            'tax_exemption_reason_code' => 'VATEX-SA-OOS',
            'tax_exemption_reason' => 'Out of scope of VAT',
        ]];
        $fixture['totals'] = [
            'subtotal' => '120.00',
            'discount_amount' => '0.00',
            'tax_amount' => '0.00',
            'total_amount' => '120.00',
        ];

        $data = \Ahmedgamal\Zatca\Data\InvoiceData::fromArray($fixture);
        (new \Ahmedgamal\Zatca\Xml\InvoiceValidator())->validate($data);
        $xml = (new \Ahmedgamal\Zatca\Xml\InvoiceBuilder())->build($data);

        $this->assertStringContainsString('<cbc:TaxExemptionReasonCode>VATEX-SA-OOS</cbc:TaxExemptionReasonCode>', $xml);
    }
}
