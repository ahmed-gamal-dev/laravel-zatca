<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Xml;

use Ahmedgamal\Zatca\Data\InvoiceData;
use DomainException;
use InvalidArgumentException;

/** Local checks extracted from the source validator; not XSD or authority validation. */
final class InvoiceValidator
{
    public function validate(InvoiceData $invoice): void
    {
        $data = $invoice->toArray();
        foreach (['name', 'vat_number', 'registration_number', 'street_name', 'building_number', 'district', 'city', 'postal_code', 'country_code'] as $field) {
            $this->required($data['seller'][$field] ?? null, 'seller.'.$field);
        }
        foreach (['seller', 'buyer'] as $party) {
            foreach (['name', 'vat_number', 'tax_number', 'registration_number', 'other_id', 'street_name', 'building_number', 'additional_number', 'district', 'city', 'postal_code', 'country_code'] as $field) {
                if (isset($data[$party][$field]) && $data[$party][$field] !== '') {
                    $this->required($data[$party][$field], $party.'.'.$field);
                }
            }
        }
        $h = $data['invoice'];
        $this->validateIdentifiers($data);
        foreach (['number', 'uuid', 'issue_date', 'issue_time', 'type_code', 'type_name', 'currency_code'] as $field) {
            $this->required($h[$field] ?? null, 'invoice.'.$field);
        }
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $h['uuid'])) {
            throw new DomainException('Supply a stable UUID v4.');
        }
        if (! in_array($h['type_code'], ['388', '381', '383'], true) || ! in_array($h['type_name'], ['0100000', '0200000'], true)) {
            throw new DomainException('Only standard and simplified ordinary invoices, credit notes and debit notes are supported.');
        }
        if ($h['currency_code'] !== 'SAR') {
            throw new DomainException('Non-SAR invoices require explicit SAR conversion, which is not supported.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $h['issue_date']);
        if (! $date || $date->format('Y-m-d') !== $h['issue_date'] || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\dZ$/D', $h['issue_time'])) {
            throw new DomainException('Issue date and time must be valid UTC values (Y-m-d, H:i:sZ).');
        }
        if (isset($h['supply_date'])) {
            $supply = is_string($h['supply_date']) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $h['supply_date']) : false;
            if (! $supply || $supply->format('Y-m-d') !== $h['supply_date']) {
                throw new DomainException('Supply date must be valid Y-m-d.');
            }
        }
        if ($h['type_name'] === '0100000' && ($h['supply_date'] ?? null) === null) {
            throw new DomainException('BR-KSA-15: a standard tax invoice requires invoice.supply_date.');
        }
        if (in_array($h['type_code'], ['381', '383'], true) && trim((string) ($h['billing_reference'] ?? '')) === '') {
            throw new DomainException('BR-KSA-56: a credit or debit note requires invoice.billing_reference.');
        }
        if (isset($h['payment_means_code']) && (! is_string($h['payment_means_code']) || ! preg_match('/^\d{1,2}$/D', $h['payment_means_code']))) {
            throw new InvalidArgumentException('BR-CL-16: invoice.payment_means_code must be a UNCL4461 code such as 10 or 30.');
        }
        if ($h['type_name'] === '0100000') {
            foreach (['name', 'vat_number', 'street_name', 'building_number', 'district', 'city', 'postal_code', 'country_code'] as $field) {
                $this->required($data['buyer'][$field] ?? null, 'buyer.'.$field);
            }
        }
        if (isset($h['tax_breakdown'])) {
            throw new DomainException('Supply explicit line tax treatment; application tax snapshots are not supported.');
        }
        if (! is_int($data['chain']['icv'] ?? null)) {
            throw new DomainException('An explicit integer invoice counter is required.');
        }
        new InvoiceChain($data['chain']['icv'], $data['chain']['previous_hash'] ?? '');
        if ($data['lines'] === [] || ! array_is_list($data['lines'])) {
            throw new DomainException('At least one ordered invoice line is required.');
        }
        $net = $tax = $discount = 0;
        $groups = [];
        foreach ($data['lines'] as $line) {
            if (! is_array($line)) {
                throw new DomainException('Invoice lines must be arrays.');
            }
            $this->required($line['name'] ?? null, 'line.name');
            foreach (['tax_reason_code', 'tax_reason'] as $field) {
                if (isset($line[$field]) && $line[$field] !== '') {
                    $this->required($line[$field], 'line.'.$field);
                }
            }
            foreach (['quantity', 'unit_price', 'discount_amount', 'tax_percentage', 'tax_amount', 'line_total'] as $key) {
                Decimal::amount($line[$key] ?? null);
            }
            if (isset($line['unit_code']) && (! is_string($line['unit_code']) || ! preg_match('/^[A-Z0-9]{2,3}$/D', $line['unit_code']))) {
                throw new InvalidArgumentException('line.unit_code must be a UN/ECE unit code such as PCE, KGM or HUR.');
            }
            if (bccomp($line['quantity'], '0', 2) <= 0) {
                throw new DomainException('Invoice quantities must be positive.');
            }
            $category = $line['tax_category'] ?? 'S';
            if (! in_array($category, ['S', 'O'], true)) {
                throw new DomainException('Only S and explicitly declared O tax categories are supported.');
            }
            if ($category === 'O') {
                if (($line['tax_reason_code'] ?? null) !== 'VATEX-SA-OOS' || trim($line['tax_reason'] ?? '') === ''
                    || Decimal::cents($line['tax_percentage']) !== 0 || Decimal::cents($line['tax_amount']) !== 0) {
                    throw new DomainException('Outside-scope lines require zero VAT and an explicit taxpayer reason.');
                }
            } elseif (bccomp($line['tax_percentage'], '0', 2) <= 0 || bccomp($line['tax_percentage'], '100', 2) > 0) {
                throw new DomainException('Supply a positive standard VAT rate; no zero-rate or exemption category will be inferred.');
            }
            $priceNet = bcsub(bcmul($line['quantity'], $line['unit_price'], 4), $line['discount_amount'], 4);
            if (bccomp($priceNet, '0', 4) < 0 || abs(Decimal::roundedCents($priceNet) - Decimal::cents($line['line_total'])) > 1) {
                throw new DomainException('Quantity, price and discount do not reconcile with the line net amount.');
            }
            $expectedTax = bcdiv(bcmul($line['line_total'], $line['tax_percentage'], 4), '100', 4);
            if (abs(Decimal::roundedCents($expectedTax) - Decimal::cents($line['tax_amount'])) > 1) {
                throw new DomainException('Line VAT does not match its taxable amount and rate.');
            }
            $net += Decimal::cents($line['line_total']);
            $discount += Decimal::cents($line['discount_amount']);
            $tax += Decimal::cents($line['tax_amount']);
            $key = $category.'|'.Decimal::amount($line['tax_percentage']).'|'.($line['tax_reason_code'] ?? '').'|'.($line['tax_reason'] ?? '');
            $groups[$key] ??= ['net' => 0, 'tax' => 0, 'rate' => $line['tax_percentage']];
            $groups[$key]['net'] += Decimal::cents($line['line_total']);
            $groups[$key]['tax'] += Decimal::cents($line['tax_amount']);
        }
        foreach ($groups as $group) {
            $expected = (int) bcadd(bcdiv(bcmul((string) $group['net'], $group['rate'], 2), '100', 4), '0.5', 0);
            if ($group['tax'] !== $expected) {
                throw new DomainException('VAT breakdown tax does not reconcile after rounding.');
            }
        }
        $totals = $data['totals'];
        foreach (['subtotal', 'discount_amount', 'tax_amount', 'total_amount'] as $key) {
            Decimal::amount($totals[$key] ?? null);
        }
        if (Decimal::cents($totals['discount_amount']) !== $discount || Decimal::cents($totals['subtotal']) !== $net + $discount) {
            throw new DomainException('Invoice subtotal and aggregate line discounts must match the invoice lines.');
        }
        $headerNet = Decimal::cents($totals['subtotal']) - Decimal::cents($totals['discount_amount']);
        if ($net !== $headerNet || $tax !== Decimal::cents($totals['tax_amount']) || $net + $tax !== Decimal::cents($totals['total_amount'])) {
            throw new DomainException('Stored line amounts do not reconcile with invoice totals.');
        }
    }

    /** Local format checks for identifiers and Saudi address fields. */
    private function validateIdentifiers(array $data): void
    {
        $seller = $data['seller'];
        $buyer = $data['buyer'];

        $this->format($seller['vat_number'] ?? null, '/^3\d{13}3$/D', 'seller.vat_number', 'BR-KSA-40: a VAT registration number is 15 digits starting and ending with 3.');
        $this->format($seller['building_number'] ?? null, '/^\d{4}$/D', 'seller.building_number', 'BR-KSA-37: the seller building number must be 4 digits.');
        $this->format($seller['postal_code'] ?? null, '/^\d{5}$/D', 'seller.postal_code', 'BR-KSA-66: the seller postal code must be 5 digits.');
        if (! $this->blank($seller['additional_number'] ?? null)) {
            $this->format($seller['additional_number'], '/^\d{4}$/D', 'seller.additional_number', 'BR-KSA-64: the seller additional number must be 4 digits.');
        }
        if (! $this->blank($buyer['vat_number'] ?? null)) {
            $this->format($buyer['vat_number'], '/^3\d{13}3$/D', 'buyer.vat_number', 'BR-KSA-44: a buyer VAT registration number is 15 digits starting and ending with 3.');
        }
        if (($buyer['country_code'] ?? null) === 'SA') {
            $this->format($buyer['building_number'] ?? null, '/^\d{4}$/D', 'buyer.building_number', 'BR-KSA-63: a Saudi buyer building number must be 4 digits.');
            $this->format($buyer['postal_code'] ?? null, '/^\d{5}$/D', 'buyer.postal_code', 'BR-KSA-67: a Saudi buyer postal code must be 5 digits.');
        }
        if (! $this->blank($buyer['additional_number'] ?? null)) {
            $this->format($buyer['additional_number'], '/^\d{4}$/D', 'buyer.additional_number', 'BR-KSA-65: a buyer additional number must be 4 digits.');
        }
        foreach (['seller' => $seller, 'buyer' => $buyer] as $party => $values) {
            foreach (['registration_number', 'other_id'] as $field) {
                if (! $this->blank($values[$field] ?? null)) {
                    $this->format($values[$field], '/^[A-Za-z0-9]+$/D', $party.'.'.$field, 'BR-KSA-14: an identification number may contain only alphanumeric characters.');
                }
            }
        }
    }

    private function format(mixed $value, string $pattern, string $field, string $message): void
    {
        if (! is_string($value) || ! preg_match($pattern, $value)) {
            throw new InvalidArgumentException($message.' ('.$field.')');
        }
    }

    private function blank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function required(mixed $value, string $field): void
    {
        if (! is_string($value) || trim($value) === '' || ! mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value)) {
            throw new InvalidArgumentException('A valid UTF-8 string is required for '.$field.'.');
        }
    }
}
