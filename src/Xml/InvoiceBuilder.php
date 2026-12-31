<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Xml;

use Ahmedgamal\Zatca\Data\InvoiceData;
use DOMDocument;
use DOMElement;

/** UBL 2.1 structure extracted from the source's pure DOM builder. */
final class InvoiceBuilder
{
    public function __construct(private InvoiceValidator $validator = new InvoiceValidator) {}

    /** Build a credit note (381) from the same normalized values as an invoice. */
    public function creditNote(InvoiceData $invoice): string
    {
        return $this->build($this->asDocumentType($invoice, '381'));
    }

    /** Build a debit note (383) from the same normalized values as an invoice. */
    public function debitNote(InvoiceData $invoice): string
    {
        return $this->build($this->asDocumentType($invoice, '383'));
    }

    private function asDocumentType(InvoiceData $invoice, string $typeCode): InvoiceData
    {
        $values = $invoice->toArray();
        $values['invoice']['type_code'] = $typeCode;

        return InvoiceData::fromArray($values);
    }

    public function build(InvoiceData $invoice): string
    {
        $this->validator->validate($invoice);
        $data = $invoice->toArray();
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;

        // UBL 2.1 namespaces and placeholders expected by the extracted signer.
        $ublNs = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
        $cac = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
        $cbc = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';
        $ext = 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2';

        $root = $doc->createElementNS($ublNs, 'Invoice');
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', $cac);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', $cbc);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ext', $ext);
        $doc->appendChild($root);

        $root->appendChild($doc->createElementNS($ext, 'ext:UBLExtensions'));

        $h = $data['invoice'];
        $cur = $h['currency_code'];

        $this->cbc($doc, $root, $cbc, 'ProfileID', 'reporting:1.0');
        $this->cbc($doc, $root, $cbc, 'ID', (string) $h['number']);
        $this->cbc($doc, $root, $cbc, 'UUID', (string) $h['uuid']);
        $this->cbc($doc, $root, $cbc, 'IssueDate', (string) $h['issue_date']);
        // Explicit UTC time also supplies phase-2 QR tag 3.
        $this->cbc($doc, $root, $cbc, 'IssueTime', (string) $h['issue_time']);
        $typeCode = $this->cbc($doc, $root, $cbc, 'InvoiceTypeCode', (string) $h['type_code']);
        $typeCode->setAttribute('name', (string) $h['type_name']);
        $this->cbc($doc, $root, $cbc, 'DocumentCurrencyCode', $cur);
        $this->cbc($doc, $root, $cbc, 'TaxCurrencyCode', $cur);

        // Billing reference — the original invoice a credit or debit note corrects.
        if (! $this->isBlank($h['billing_reference'] ?? null)) {
            $billing = $this->cac($doc, $root, $cac, 'BillingReference');
            $documentReference = $this->cac($doc, $billing, $cac, 'InvoiceDocumentReference');
            $this->cbc($doc, $documentReference, $cbc, 'ID', (string) $h['billing_reference']);
        }

        // ICV — this invoice's permanent, sequential chain position.
        $icvRef = $this->cac($doc, $root, $cac, 'AdditionalDocumentReference');
        $this->cbc($doc, $icvRef, $cbc, 'ID', 'ICV');
        $this->cbc($doc, $icvRef, $cbc, 'UUID', (string) ($data['chain']['icv'] ?? '1'));

        // PIH — base64-encoded hash of the previous invoice in the chain
        // (or the documented "first invoice" placeholder — see InvoiceChain::FIRST_PREVIOUS_HASH).
        $pihRef = $this->cac($doc, $root, $cac, 'AdditionalDocumentReference');
        $this->cbc($doc, $pihRef, $cbc, 'ID', 'PIH');
        $pihAttachment = $this->cac($doc, $pihRef, $cac, 'Attachment');
        $pihObject = $this->cbc($doc, $pihAttachment, $cbc, 'EmbeddedDocumentBinaryObject', (string) $data['chain']['previous_hash']);
        $pihObject->setAttribute('mimeCode', 'text/plain');

        // QR placeholder — stripped and replaced with the real QR by InvoiceSign
        // when this invoice is actually signed. Left as a clear placeholder here
        // so a viewer of the unsigned foundation XML can't mistake it for real.
        $qrRef = $this->cac($doc, $root, $cac, 'AdditionalDocumentReference');
        $this->cbc($doc, $qrRef, $cbc, 'ID', 'QR');
        $qrAttachment = $this->cac($doc, $qrRef, $cac, 'Attachment');
        $qrObject = $this->cbc($doc, $qrAttachment, $cbc, 'EmbeddedDocumentBinaryObject', 'UNSIGNED_PLACEHOLDER');
        $qrObject->setAttribute('mimeCode', 'text/plain');

        // Signature placeholder — stripped and replaced by InvoiceSign when signed.
        $sigRef = $this->cac($doc, $root, $cac, 'Signature');
        $this->cbc($doc, $sigRef, $cbc, 'ID', 'urn:oasis:names:specification:ubl:signature:Invoice');
        $this->cbc($doc, $sigRef, $cbc, 'SignatureMethod', 'urn:oasis:names:specification:ubl:dsig:enveloped:xades');

        // Seller.
        $supplier = $this->cac($doc, $root, $cac, 'AccountingSupplierParty');
        $this->buildParty($doc, $supplier, $cac, $cbc, $data['seller']);

        // Buyer.
        $customer = $this->cac($doc, $root, $cac, 'AccountingCustomerParty');
        $this->buildParty($doc, $customer, $cac, $cbc, $data['buyer']);

        if (! empty($h['supply_date'])) {
            $delivery = $this->cac($doc, $root, $cac, 'Delivery');
            $this->cbc($doc, $delivery, $cbc, 'ActualDeliveryDate', (string) $h['supply_date']);
        }

        // Payment means (BR-49): a standard invoice without a code is rejected.
        // 30 (credit transfer) is the ZATCA default for a B2B tax invoice.
        $paymentMeans = $this->cac($doc, $root, $cac, 'PaymentMeans');
        $this->cbc($doc, $paymentMeans, $cbc, 'PaymentMeansCode', (string) ($h['payment_means_code'] ?? '30'));
        if (in_array((string) ($h['type_code'] ?? '388'), ['381', '383'], true)) {
            $note = trim((string) ($h['instruction_note'] ?? $h['reason'] ?? ''));
            $this->cbc($doc, $paymentMeans, $cbc, 'InstructionNote', $note !== '' ? $note : 'Credit/Debit note adjustment');
        }

        // Tax total.
        $taxTotal = $this->cac($doc, $root, $cac, 'TaxTotal');
        $this->amountEl($doc, $taxTotal, $cbc, 'TaxAmount', $data['totals']['tax_amount'], $cur);

        // BR-CO-18 / XML standard section 9.6: one breakdown per VAT rate.
        // Keep the first (accounting-currency) total summary-only: the QR
        // reader takes its text content. The second contains the breakdown.
        $breakdown = $this->cac($doc, $root, $cac, 'TaxTotal');
        $this->amountEl($doc, $breakdown, $cbc, 'TaxAmount', $data['totals']['tax_amount'], $cur);
        $groups = [];
        foreach ($data['lines'] as $line) {
            $rate = $this->amount($line['tax_percentage']);
            $categoryCode = $line['tax_category'] ?? 'S';
            $key = $categoryCode.'|'.$rate.'|'.($line['tax_reason_code'] ?? '').'|'.($line['tax_reason'] ?? '');
            $groups[$key] ??= ['net' => 0, 'tax' => 0, 'rate' => $rate, 'category' => $categoryCode, 'reason_code' => $line['tax_reason_code'] ?? null, 'reason' => $line['tax_reason'] ?? null];
            $groups[$key]['net'] += Decimal::cents($line['line_total']);
            $groups[$key]['tax'] += Decimal::cents($line['tax_amount']);
        }
        foreach ($groups as $rate => $amounts) {
            $subtotal = $this->cac($doc, $breakdown, $cac, 'TaxSubtotal');
            $this->amountEl($doc, $subtotal, $cbc, 'TaxableAmount', Decimal::fromCents($amounts['net']), $cur);
            $this->amountEl($doc, $subtotal, $cbc, 'TaxAmount', Decimal::fromCents($amounts['tax']), $cur);
            $category = $this->cac($doc, $subtotal, $cac, 'TaxCategory');
            $this->cbc($doc, $category, $cbc, 'ID', $amounts['category']);
            // Emit the declared zero rate for O as well. Omitting BT-119 caused
            // BR-CO-17 in Simulation even though its taxable amount and VAT were
            // correct. This is XML metadata, not a change to the tax treatment.
            $this->cbc($doc, $category, $cbc, 'Percent', (string) $amounts['rate']);
            if ($amounts['reason_code']) {
                $this->cbc($doc, $category, $cbc, 'TaxExemptionReasonCode', $amounts['reason_code']);
            }
            if ($amounts['reason']) {
                $this->cbc($doc, $category, $cbc, 'TaxExemptionReason', $amounts['reason']);
            }
            $scheme = $this->cac($doc, $category, $cac, 'TaxScheme');
            $this->cbc($doc, $scheme, $cbc, 'ID', 'VAT');
        }

        // Legal monetary total.
        // The supplied discount aggregates line allowances, not a second document allowance.
        $netTotal = bcsub($data['totals']['subtotal'], $data['totals']['discount_amount'], 2);
        $legal = $this->cac($doc, $root, $cac, 'LegalMonetaryTotal');
        $this->amountEl($doc, $legal, $cbc, 'LineExtensionAmount', $netTotal, $cur);
        $this->amountEl($doc, $legal, $cbc, 'TaxExclusiveAmount', $netTotal, $cur);
        $this->amountEl($doc, $legal, $cbc, 'TaxInclusiveAmount', $data['totals']['total_amount'], $cur);
        $this->amountEl($doc, $legal, $cbc, 'AllowanceTotalAmount', '0.00', $cur);
        $this->amountEl($doc, $legal, $cbc, 'PayableAmount', $data['totals']['total_amount'], $cur);

        // Lines.
        foreach ($data['lines'] as $i => $line) {
            $this->buildLine($doc, $root, $cac, $cbc, $line, $i + 1, $cur);
        }

        return $doc->saveXML();
    }

    // ----------------------------------------------------------------------
    // XML builder helpers
    // ----------------------------------------------------------------------

    /**
     * Append a fully-populated cac:Party into the given (in-tree) container.
     * Building top-down in-tree keeps namespace declarations on the root only.
     */
    private function buildParty(DOMDocument $doc, DOMElement $container, string $cac, string $cbc, array $party): void
    {
        $partyEl = $this->cac($doc, $container, $cac, 'Party');

        // BR-KSA-08: identify the seller using the stored commercial
        // registration, never the VAT number or a fabricated fallback.
        if (! $this->isBlank($party['registration_number'] ?? null)) {
            $identification = $this->cac($doc, $partyEl, $cac, 'PartyIdentification');
            $id = $this->cbc($doc, $identification, $cbc, 'ID', (string) $party['registration_number']);
            $id->setAttribute('schemeID', 'CRN');
        }
        if (! $this->isBlank($party['other_id'] ?? null)) {
            $identification = $this->cac($doc, $partyEl, $cac, 'PartyIdentification');
            $id = $this->cbc($doc, $identification, $cbc, 'ID', (string) $party['other_id']);
            $id->setAttribute('schemeID', 'OTH');
        }

        // Postal address (seller has structured national address; buyer best-effort).
        $address = $this->cac($doc, $partyEl, $cac, 'PostalAddress');
        if (! $this->isBlank($party['street_name'] ?? null)) {
            $this->cbc($doc, $address, $cbc, 'StreetName', (string) $party['street_name']);
        }
        if (! $this->isBlank($party['building_number'] ?? null)) {
            $this->cbc($doc, $address, $cbc, 'BuildingNumber', (string) $party['building_number']);
        }
        if (! $this->isBlank($party['additional_number'] ?? null)) {
            $this->cbc($doc, $address, $cbc, 'PlotIdentification', (string) $party['additional_number']);
        }
        if (! $this->isBlank($party['district'] ?? null)) {
            $this->cbc($doc, $address, $cbc, 'CitySubdivisionName', (string) $party['district']);
        }
        if (! $this->isBlank($party['city'] ?? null)) {
            $this->cbc($doc, $address, $cbc, 'CityName', (string) $party['city']);
        }
        if (! $this->isBlank($party['postal_code'] ?? null)) {
            $this->cbc($doc, $address, $cbc, 'PostalZone', (string) $party['postal_code']);
        }
        if (! $this->isBlank($party['country_code'] ?? null)) {
            $country = $this->cac($doc, $address, $cac, 'Country');
            $this->cbc($doc, $country, $cbc, 'IdentificationCode', (string) $party['country_code']);
        }

        // Tax scheme (VAT). Seller VAT validated as required; buyer tax optional.
        $taxId = $this->firstFilled([$party['vat_number'] ?? null, $party['tax_number'] ?? null]);
        if ($taxId !== null) {
            $partyTax = $this->cac($doc, $partyEl, $cac, 'PartyTaxScheme');
            $this->cbc($doc, $partyTax, $cbc, 'CompanyID', $taxId);
            $scheme = $this->cac($doc, $partyTax, $cac, 'TaxScheme');
            $this->cbc($doc, $scheme, $cbc, 'ID', 'VAT');
        }

        // Legal entity name. Omitted when the party has none, so an anonymous
        // buyer never produces an empty cbc:RegistrationName element.
        if (! $this->isBlank($party['name'] ?? null)) {
            $legalEntity = $this->cac($doc, $partyEl, $cac, 'PartyLegalEntity');
            $this->cbc($doc, $legalEntity, $cbc, 'RegistrationName', (string) $party['name']);
        }
    }

    /**
     * Append a fully-populated cac:InvoiceLine into the given (in-tree) parent.
     */
    private function buildLine(DOMDocument $doc, DOMElement $parent, string $cac, string $cbc, array $line, int $index, string $cur): void
    {
        $lineEl = $this->cac($doc, $parent, $cac, 'InvoiceLine');
        $this->cbc($doc, $lineEl, $cbc, 'ID', (string) $index);

        $qty = $this->cbc($doc, $lineEl, $cbc, 'InvoicedQuantity', (string) ($line['quantity'] ?? '0'));
        $qty->setAttribute('unitCode', (string) ($line['unit_code'] ?? 'PCE'));

        $this->amountEl($doc, $lineEl, $cbc, 'LineExtensionAmount', $line['line_total'] ?? '0.00', $cur);

        if (bccomp($line['discount_amount'], '0', 2) > 0) {
            $allowance = $this->cac($doc, $lineEl, $cac, 'AllowanceCharge');
            $this->cbc($doc, $allowance, $cbc, 'ChargeIndicator', 'false');
            $this->cbc($doc, $allowance, $cbc, 'AllowanceChargeReason', 'Discount');
            $this->amountEl($doc, $allowance, $cbc, 'Amount', $line['discount_amount'], $cur);
        }

        // Per-line tax (local foundation only).
        $taxTotal = $this->cac($doc, $lineEl, $cac, 'TaxTotal');
        $this->amountEl($doc, $taxTotal, $cbc, 'TaxAmount', $line['tax_amount'] ?? '0.00', $cur);
        // KSA-12 / BR-KSA-53: line amount including VAT (not a rounding delta).
        $this->amountEl($doc, $taxTotal, $cbc, 'RoundingAmount', bcadd($line['line_total'], $line['tax_amount'], 2), $cur);

        // Item.
        $item = $this->cac($doc, $lineEl, $cac, 'Item');
        $this->cbc($doc, $item, $cbc, 'Name', (string) ($line['name'] ?? ''));
        if (! $this->isBlank($line['tax_percentage'] ?? null)) {
            $taxCat = $this->cac($doc, $item, $cac, 'ClassifiedTaxCategory');
            $this->cbc($doc, $taxCat, $cbc, 'ID', $line['tax_category'] ?? 'S');
            if (($line['tax_category'] ?? 'S') !== 'O') {
                $this->cbc($doc, $taxCat, $cbc, 'Percent', (string) $line['tax_percentage']);
            }
            $scheme = $this->cac($doc, $taxCat, $cac, 'TaxScheme');
            $this->cbc($doc, $scheme, $cbc, 'ID', 'VAT');
        }

        // Price.
        $price = $this->cac($doc, $lineEl, $cac, 'Price');
        $this->amountEl($doc, $price, $cbc, 'PriceAmount', $line['unit_price'] ?? '0.00', $cur);
    }

    /** Create a cac:* element, append it to the (in-tree) parent, and return it. */
    private function cac(DOMDocument $doc, DOMElement $parent, string $cac, string $name): DOMElement
    {
        $el = $doc->createElementNS($cac, 'cac:'.$name);
        $parent->appendChild($el);

        return $el;
    }

    private function cbc(DOMDocument $doc, DOMElement $parent, string $cbc, string $name, string $value): DOMElement
    {
        $el = $doc->createElementNS($cbc, 'cbc:'.$name);
        $el->appendChild($doc->createTextNode($this->xmlSafe($value)));
        $parent->appendChild($el);

        return $el;
    }

    private function amountEl(DOMDocument $doc, DOMElement $parent, string $cbc, string $name, $value, string $cur): DOMElement
    {
        $el = $this->cbc($doc, $parent, $cbc, $name, $value === null || $value === '' ? '0.00' : (string) $value);
        $el->setAttribute('currencyID', $cur);

        return $el;
    }

    /** Escape only what DOMDocument doesn't (it handles entities itself; this guards control chars). */
    private function xmlSafe(string $value): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? $value;
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function firstFilled(array $values): ?string
    {
        foreach ($values as $value) {
            if (! $this->isBlank($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    private function amount(mixed $value): string
    {
        return Decimal::amount($value);
    }
}
