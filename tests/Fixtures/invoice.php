<?php

declare(strict_types=1);

// Synthetic payload shaped from the source XML regression tests. No real taxpayer,
// customer, invoice, address or credential values are retained.
return [
    'seller' => [
        'name' => 'Fake Seller & Sons',
        'vat_number' => 'VAT-FAKE-0001',
        'registration_number' => 'CRN-FAKE-0001',
        'street_name' => 'Fake Seller Street',
        'building_number' => 'FAKE-BUILDING-1',
        'additional_number' => 'FAKE-ADDITIONAL-1',
        'district' => 'Fake Seller District',
        'city' => 'Fake Seller City',
        'postal_code' => 'FAKE-POSTAL-1',
        'country_code' => 'SA',
    ],
    'buyer' => [
        'name' => 'Fake Buyer <Example>',
        'vat_number' => 'VAT-FAKE-0002',
        'street_name' => 'Fake Buyer Street',
        'building_number' => 'FAKE-BUILDING-2',
        'district' => 'Fake Buyer District',
        'city' => 'Fake Buyer City',
        'postal_code' => 'FAKE-POSTAL-2',
        'country_code' => 'SA',
    ],
    'invoice' => [
        'number' => 'FAKE-INVOICE-0001',
        'uuid' => '00000000-0000-4000-8000-000000000001',
        'issue_date' => '2030-01-01',
        'issue_time' => '10:00:00Z',
        'supply_date' => '2030-01-01',
        'type_code' => '388',
        'type_name' => '0100000',
        'currency_code' => 'SAR',
    ],
    'chain' => [
        'icv' => 1,
        // Documented protocol seed: base64 of the hexadecimal SHA-256 of "0".
        'previous_hash' => 'NWZlY2ViNjZmZmM4NmYzOGQ5NTI3ODZjNmQ2OTZjNzljMmRiYzIzOWRkNGU5MWI0NjcyOWQ3M2EyN2ZiNTdlOQ==',
    ],
    'totals' => ['subtotal' => '200.00', 'discount_amount' => '20.00', 'tax_amount' => '27.00', 'total_amount' => '207.00'],
    'lines' => [[
        'name' => 'Fake Item & Service',
        'quantity' => '2.00',
        'unit_price' => '100.00',
        'discount_amount' => '20.00',
        'tax_percentage' => '15.00',
        'tax_amount' => '27.00',
        'line_total' => '180.00',
        'tax_category' => 'S',
    ]],
];
