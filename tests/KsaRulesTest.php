<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Api\ResponseParser;
use Ahmedgamal\Zatca\Data\InvoiceData;
use Ahmedgamal\Zatca\Data\SignedInvoice;
use Ahmedgamal\Zatca\Xml\InvoiceBuilder;
use DomainException;
use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

/** ZATCA business rules that are cheap to check locally, each naming its rule. */
class KsaRulesTest extends TestCase
{
    public function test_standard_invoice_carries_payment_means_by_default(): void
    {
        $xp = $this->xpath((new InvoiceBuilder)->build(InvoiceData::fromArray($this->fixture())));

        $this->assertSame('30', $xp->evaluate('string(/i:Invoice/cac:PaymentMeans/cbc:PaymentMeansCode)'));
        $this->assertSame(1, $xp->query('/i:Invoice/cac:PaymentMeans')->length);
    }

    public function test_payment_means_code_can_be_selected(): void
    {
        $values = $this->fixture();
        $values['invoice']['payment_means_code'] = '10';
        $xp = $this->xpath((new InvoiceBuilder)->build(InvoiceData::fromArray($values)));

        $this->assertSame('10', $xp->evaluate('string(/i:Invoice/cac:PaymentMeans/cbc:PaymentMeansCode)'));
    }

    #[DataProvider('invalidPaymentMeans')]
    public function test_invalid_payment_means_code_is_rejected(mixed $code): void
    {
        $values = $this->fixture();
        $values['invoice']['payment_means_code'] = $code;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('BR-CL-16');
        (new InvoiceBuilder)->build(InvoiceData::fromArray($values));
    }

    public static function invalidPaymentMeans(): array
    {
        return [
            'text' => ['bank transfer'],
            'too long' => ['100'],
            'integer' => [30],
        ];
    }

    public function test_standard_invoice_requires_a_supply_date(): void
    {
        $values = $this->fixture();
        unset($values['invoice']['supply_date']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('BR-KSA-15');
        (new InvoiceBuilder)->build(InvoiceData::fromArray($values));
    }

    public function test_simplified_invoice_does_not_require_a_supply_date(): void
    {
        $values = $this->fixture();
        unset($values['invoice']['supply_date']);
        $values['invoice']['type_name'] = '0200000';
        $xp = $this->xpath((new InvoiceBuilder)->build(InvoiceData::fromArray($values)));

        $this->assertSame(0, $xp->query('//cac:Delivery')->length);
        $this->assertSame('0200000', $xp->evaluate('string(/i:Invoice/cbc:InvoiceTypeCode/@name)'));
    }

    public function test_credit_and_debit_notes_reference_the_original_invoice(): void
    {
        $values = $this->fixture();
        $values['invoice']['billing_reference'] = 'INV-2029-0007';
        $builder = new InvoiceBuilder;

        foreach (['creditNote' => '381', 'debitNote' => '383'] as $method => $code) {
            $xp = $this->xpath($builder->{$method}(InvoiceData::fromArray($values)));

            $this->assertSame($code, $xp->evaluate('string(/i:Invoice/cbc:InvoiceTypeCode)'), $method);
            $this->assertSame('0100000', $xp->evaluate('string(/i:Invoice/cbc:InvoiceTypeCode/@name)'), $method);
            $this->assertSame('INV-2029-0007', $xp->evaluate('string(/i:Invoice/cac:BillingReference/cac:InvoiceDocumentReference/cbc:ID)'), $method);
            $this->assertSame('30', $xp->evaluate('string(/i:Invoice/cac:PaymentMeans/cbc:PaymentMeansCode)'), $method);
            $this->assertSame('207.00', $xp->evaluate('string(//cac:LegalMonetaryTotal/cbc:PayableAmount)'), $method);
        }
    }

    public function test_simplified_credit_note_keeps_the_simplified_subtype(): void
    {
        $values = $this->fixture();
        $values['invoice']['type_name'] = '0200000';
        $values['invoice']['billing_reference'] = 'INV-2029-0007';
        $xp = $this->xpath((new InvoiceBuilder)->creditNote(InvoiceData::fromArray($values)));

        $this->assertSame('381', $xp->evaluate('string(/i:Invoice/cbc:InvoiceTypeCode)'));
        $this->assertSame('0200000', $xp->evaluate('string(/i:Invoice/cbc:InvoiceTypeCode/@name)'));
    }

    public function test_a_note_without_a_billing_reference_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('BR-KSA-56');
        (new InvoiceBuilder)->creditNote(InvoiceData::fromArray($this->fixture()));
    }

    public function test_an_anonymous_buyer_has_no_registration_name_element(): void
    {
        $values = $this->fixture();
        $values['invoice']['type_name'] = '0200000';
        $values['buyer'] = [];
        $xp = $this->xpath((new InvoiceBuilder)->build(InvoiceData::fromArray($values)));

        $this->assertSame(1, $xp->query('//cac:AccountingCustomerParty')->length);
        $this->assertSame(0, $xp->query('//cac:AccountingCustomerParty//cac:PartyLegalEntity')->length);
        $this->assertSame(0, $xp->query('//cbc:RegistrationName[not(normalize-space())]')->length);
    }

    public function test_unit_code_defaults_and_can_be_set_per_line(): void
    {
        $values = $this->fixture();
        $values['lines'][0]['unit_code'] = 'HUR';
        $xp = $this->xpath((new InvoiceBuilder)->build(InvoiceData::fromArray($values)));

        $this->assertSame('HUR', $xp->evaluate('string(//cac:InvoiceLine/cbc:InvoicedQuantity/@unitCode)'));
    }

    public function test_invalid_unit_code_is_rejected(): void
    {
        $values = $this->fixture();
        $values['lines'][0]['unit_code'] = 'pieces';

        $this->expectException(InvalidArgumentException::class);
        (new InvoiceBuilder)->build(InvoiceData::fromArray($values));
    }

    #[DataProvider('invalidIdentifiers')]
    public function test_identifier_formats_are_checked_locally(string $path, mixed $value, string $rule): void
    {
        $values = $this->fixture();
        $target = &$values;
        foreach (explode('.', $path) as $part) {
            $target = &$target[$part];
        }
        $target = $value;
        unset($target);

        try {
            (new InvoiceBuilder)->build(InvoiceData::fromArray($values));
            $this->fail('An invalid identifier was accepted: '.$path);
        } catch (InvalidArgumentException $error) {
            $this->assertStringContainsString($rule, $error->getMessage());
        }
    }

    public static function invalidIdentifiers(): array
    {
        return [
            'seller VAT too short' => ['seller.vat_number', '39999999999999', 'BR-KSA-40'],
            'seller VAT wrong prefix' => ['seller.vat_number', '499999999999993', 'BR-KSA-40'],
            'seller building number' => ['seller.building_number', '123', 'BR-KSA-37'],
            'seller additional number' => ['seller.additional_number', '567', 'BR-KSA-64'],
            'seller postal code' => ['seller.postal_code', '1221', 'BR-KSA-66'],
            'buyer VAT too short' => ['buyer.vat_number', '30000000000000', 'BR-KSA-44'],
            'buyer building number' => ['buyer.building_number', '432', 'BR-KSA-63'],
            'buyer postal code' => ['buyer.postal_code', '2343', 'BR-KSA-67'],
            'buyer additional number' => ['buyer.additional_number', '876', 'BR-KSA-65'],
            'CRN with punctuation' => ['seller.registration_number', '1010-123', 'BR-KSA-14'],
        ];
    }

    public function test_http_303_reports_a_wrong_document_type(): void
    {
        $result = (new ResponseParser)->invoice(['status' => 'PASS'], 303, 'reporting');

        $this->assertFalse($result->received);
        $this->assertFalse($result->accepted);
        $this->assertSame('wrong_document_type', $result->reason);
        $this->assertSame(303, $result->httpStatus);
    }

    public function test_signed_invoice_redacts_itself_in_json_and_refuses_serialization(): void
    {
        $signed = new SignedInvoice(
            '<Invoice>sensitive document</Invoice>',
            base64_encode(str_repeat("\0", 32)),
            'QR-PAYLOAD',
            'STAMP-VALUE',
            '00000000-0000-4000-8000-000000000001',
        );

        $json = json_encode($signed, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('QR-PAYLOAD', $json);
        $this->assertStringNotContainsString('STAMP-VALUE', $json);
        $this->assertStringNotContainsString('sensitive document', $json);

        $this->expectException(LogicException::class);
        serialize($signed);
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

        return $xp;
    }
}
