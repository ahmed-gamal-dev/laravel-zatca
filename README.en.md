# Laravel ZATCA

[العربية](README.ar.md) | English

ZATCA (Saudi e-invoicing, Fatoora) Phase 2 toolkit for Laravel: builds UBL 2.1 invoice XML, computes the invoice hash, signs it with the EGS certificate, generates the TLV/base64 QR, and calls the Fatoora APIs for onboarding (CSR, compliance CSID, production CSID), compliance checks, clearance and reporting.

The package is stateless. It takes explicit values and returns values. It ships no models, migrations, routes, jobs, queues or credential storage, and it adds no artisan commands.

- Packagist: https://packagist.org/packages/ahmedgamal/laravel-zatca
- GitHub: https://github.com/ahmed-gamal-dev/laravel-zatca
- License: MIT

## What it covers

| Area | Status |
| --- | --- |
| Phase 1 QR (5 TLV fields, no signing) | Yes, `Qr\QrCode::phase1()` |
| Phase 2 QR (up to 9 TLV fields) | Yes, embedded in the signed XML |
| UBL 2.1 invoice XML | Standard tax invoice (`0100000`), simplified tax invoice (`0200000`), credit note (`381`) and debit note (`383`) |
| Payment means (BR-49) | Always emitted, `30` by default and selectable per invoice |
| Unit of measure per line | Yes, `unit_code`, `PCE` by default |
| Invoice hash (BR-KSA-26 transform) | Yes |
| XAdES signature with secp256k1 EC key | Yes, embedded in `ext:UBLExtensions` |
| CSR generation, fresh key or reused key | Yes, per environment template |
| Compliance CSID, production CSID | Yes |
| Compliance invoice check | Yes |
| Clearance (standard invoices) | Yes |
| Reporting (simplified invoices) | Yes |
| Response parsing with ZATCA codes preserved | Yes |

## What it does not cover

Read this before planning the integration. These are code facts, not disclaimers:

- **What a credit or debit note can express.** A note is built from the same normalized values as an invoice, with positive amounts and `invoice.billing_reference` naming the corrected document, which is how ZATCA expects notes. Partial notes, several original invoices in one note and prepayment references are not modelled.
- **VAT categories `Z` and `E`.** Only `S` (standard) and `O` (outside scope, with `VATEX-SA-OOS` and a taxpayer reason) are supported.
- **Currencies other than SAR.** No conversion, no foreign-currency invoice.
- **Invoice subtypes** beyond `0100000` and `0200000`: no export flag, no third-party, nominal or summary invoice, no self-billed invoice, no prepayment references.
- **Document-level allowances and charges.** Line discounts only, aggregated into `discount_amount`.
- **QR image rendering, PDF, invoice design.** The package returns the base64 QR payload.
- **Persistence and chain safety.** No models, no migrations, no ICV allocation, no locking. The host must allocate the counter and previous hash atomically and store the signed XML bytes.
- **Credential storage, encryption, rotation, OTP automation.**
- **Retries, queues, reconciliation.** A timeout is an uncertain submission outcome and the host must resolve it.
- **ZATCA's own Schematron and SDK.** CI validates signed documents against the official UBL 2.1 schema and checks the business rules that matter locally, but ZATCA's Schematron and SDK are not run, and nothing here has been submitted to a live ZATCA environment. The sandbox is still the first real test.

## Requirements

- PHP `^8.2`
- Laravel 12 or 13 (`illuminate/http` and `illuminate/support` `^12.0|^13.0`)
- Extensions: `bcmath`, `dom`, `libxml`, `json`, `mbstring`, `openssl` (with secp256k1 support)

### Laravel 13

The constraints on `main` accept `^12.0|^13.0`. The published release (`v1.0.1`) still declares `^12.0`, and on a Laravel 13 application Composer refuses it, because `laravel/framework` replaces those components at its own version. If you install before the next tag, use the repository directly:

```bash
git clone https://github.com/ahmed-gamal-dev/laravel-zatca.git packages/laravel-zatca
composer config repositories.zatca path packages/laravel-zatca
composer require ahmedgamal/laravel-zatca:@dev
```

## Install

```bash
composer require ahmedgamal/laravel-zatca
php artisan vendor:publish --tag=zatca-config
```

That is the only artisan command the package provides. There are no migrations to publish and no other tags.

`v1.0.1` on Packagist points at the current `main` commit, so `composer require` gives you the code in this repository today. There is no need for a VCS repository entry unless you are on Laravel 13 (see above).

Laravel discovers `Ahmedgamal\Zatca\ZatcaServiceProvider`. The container binds `ZatcaConfig` and `Api\ZatcaClient`. XML, QR, CSR and signing classes are plain objects you instantiate yourself.

## Configuration

All values come from `config/zatca.php`, which reads environment variables only. Configuration caching works normally.

| Config key | Environment variable | Default | Purpose |
| --- | --- | --- | --- |
| `api_enabled` | `ZATCA_API_ENABLED` | `false` | Master switch for HTTP calls. Must be the literal `true`; the check is strict, so `1` fails. Local XML, QR, CSR and signing do not need it. |
| `production_enabled` | `ZATCA_PRODUCTION_ENABLED` | `false` | Second switch, required only when `environment` is `production`. |
| `environment` | `ZATCA_ENV` | `sandbox` | `sandbox`, `simulation` or `production`. Any other value throws. |
| `http_timeout` | `ZATCA_HTTP_TIMEOUT` | `30` | Response timeout in seconds, 1 to 300. |
| `connect_timeout` | `ZATCA_CONNECT_TIMEOUT` | `10` | Connection timeout in seconds, 1 to 300. |
| `environments.sandbox.base_url` | `ZATCA_SANDBOX_BASE_URL` | empty | API root including the environment path prefix. |
| `environments.simulation.base_url` | `ZATCA_SIMULATION_BASE_URL` | empty | Same, for simulation. |
| `environments.production.base_url` | `ZATCA_PRODUCTION_BASE_URL` | empty | Same, for production. |
| `paths.compliance_csid` | `ZATCA_COMPLIANCE_CSID_PATH` | `/compliance` | Compliance CSID issuance. |
| `paths.compliance_invoices` | `ZATCA_COMPLIANCE_INVOICES_PATH` | `/compliance/invoices` | Compliance invoice check. |
| `paths.production_csid` | `ZATCA_PRODUCTION_CSID_PATH` | `/production/csids` | Production CSID exchange. |
| `paths.reporting` | `ZATCA_REPORTING_PATH` | `/invoices/reporting/single` | Simplified invoice reporting. |
| `paths.clearance` | `ZATCA_CLEARANCE_PATH` | `/invoices/clearance/single` | Standard invoice clearance. |

`.env` for a sandbox test:

```dotenv
ZATCA_API_ENABLED=true
ZATCA_ENV=sandbox
ZATCA_SANDBOX_BASE_URL=https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal
```

Blank URLs, unknown environments, credentials inside the URL, non-HTTPS URLs and relative paths that are not absolute throw `InvalidArgumentException` before any request. There are no automatic retries and no redirects; `allow_redirects` is off so credentials never follow a redirect.

## Environments

| Environment | API root | What it is |
| --- | --- | --- |
| Sandbox | `https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal` | Open test environment. Any VAT number that matches the format works. Compliance checks are not required, so a production CSID can be requested right after the compliance CSID. |
| Simulation | `https://gw-fatoora.zatca.gov.sa/e-invoicing/simulation` | Real taxpayer data, ZATCA's pre-production. Compliance checks are required before the production CSID. |
| Production | `https://gw-fatoora.zatca.gov.sa/e-invoicing/core` | Live invoices. Clearance and reporting are legally binding. |

The base URL must include the environment prefix, because the package appends only the relative path. `https://gw-fatoora.zatca.gov.sa` alone produces 404s.

Credentials are per environment. A sandbox CSID does not work in simulation, and a compliance CSID does not work on clearance or reporting.

## Onboarding

The flow is the same in every environment, with different templates and checks.

**1. CSR.** The CSR template depends on the environment: sandbox uses `TSTZATCA-Code-Signing`, simulation uses `PREZATCA-Code-Signing`, production uses `ZATCA-Code-Signing`. `CsrGenerator` picks it from the environment argument, so pass the environment you are onboarding for.

```php
use Ahmedgamal\Zatca\Data\CsrData;
use Ahmedgamal\Zatca\Onboarding\CsrGenerator;

$csrData = new CsrData(
    vatNumber: '311111111111113',        // 15 digits, starts and ends with 3
    solutionName: 'MyApp',
    version: '1.0.0',
    serialNumber: 'POS-0001',            // EGS serial, unique per device
    commonName: 'POS-0001',
    organizationName: 'My Company',
    organizationalUnitName: 'BR-0001',   // branch name; must be 10 digits when the 11th digit of the VAT number is 1
    countryCode: 'SA',
    registeredAddress: 'Riyadh',
    businessCategory: 'Retail',
    standard: true,                      // invoice types the EGS will send
    simplified: true,
);

$csr = (new CsrGenerator())->generate($csrData, 'sandbox');
$csr->csrPem;         // send this
$csr->privateKeyPem;  // store this, it is never recoverable
```

`standard` and `simplified` become the CSR invoice type (`1100` when both are true, `0100` when only simplified). They also decide which documents the compliance check will demand.

To regenerate a CSR with the existing key, pass it back: `generate($csrData, 'sandbox', $csr->privateKeyPem)`. The production CSID must use the same key as the CSR, so keep it.

**2. OTP.** Generate the OTP in the Fatoora portal for the EGS, then use it immediately. The package does not request or store OTPs.

**3. Compliance CSID.**

```php
$compliance = $client->complianceCsid($csr->csrPem, $otp);
if (! $compliance->success) {
    // $compliance->reason: invalid_otp, invalid_csr, missing_compliance_steps, request_failed, invalid_response
}
$complianceCredentials = $compliance->credentials();  // binarySecurityToken + secret
$complianceCertificate = $compliance->certificatePem();
$complianceRequestId   = $compliance->requestId();
```

**4. Compliance checks (simulation and production).** Sign and submit the documents the CSR declared. Sandbox accepts a production CSID request without this step; simulation and production do not, and return `missing_compliance_steps` until the checks pass.

```php
$signed = (new InvoiceSigner())->sign($xml, $complianceCertificate, $csr->privateKeyPem);
$check  = $client->complianceInvoice($signed->toRequest(), $complianceCredentials);
```

**5. Production CSID.**

```php
$production = $client->productionCsid($complianceRequestId, $complianceCredentials);
$productionCredentials = $production->credentials();
$productionCertificate = $production->certificatePem();
```

**6. Clearance and reporting** with the production credentials. The production certificate signs; the production token authenticates. They are different objects and both are needed.

## Building an invoice

`InvoiceData` takes one array with six sections: `seller`, `buyer`, `invoice`, `chain`, `totals`, `lines`.

- Amounts, quantities and rates are decimal strings with at most two decimals and at most 12 integer digits. Negative values are rejected.
- `totals.subtotal` is the sum of line net amounts plus line discounts. `totals.discount_amount` is the sum of line discounts. Header, line and VAT group totals must reconcile to the cent.
- `invoice.issue_date` is `Y-m-d` and `invoice.issue_time` is `H:i:sZ`, both UTC.
- `chain.icv` is an integer counter, `chain.previous_hash` is the previous invoice hash or `InvoiceChain::FIRST_PREVIOUS_HASH` for the first invoice.

### Standard tax invoice

```php
use Ahmedgamal\Zatca\Data\InvoiceData;
use Ahmedgamal\Zatca\Xml\InvoiceBuilder;
use Ahmedgamal\Zatca\Xml\InvoiceChain;
use Ahmedgamal\Zatca\Xml\InvoiceUuid;

$values = [
    'seller' => [
        'name' => 'Example Trading Co',
        'vat_number' => '311111111111113',
        'registration_number' => '1010123456',   // CRN, required by ZATCA
        'street_name' => 'King Fahd Road',
        'building_number' => '1234',             // 4 digits
        'additional_number' => '5678',           // 4 digits
        'district' => 'Al Olaya',
        'city' => 'Riyadh',
        'postal_code' => '12211',                // 5 digits
        'country_code' => 'SA',
    ],
    'buyer' => [
        'name' => 'Example Buyer LLC',
        'vat_number' => '300000000000003',       // required on standard invoices
        'street_name' => 'Prince Sultan Road',
        'building_number' => '4321',
        'additional_number' => '8765',
        'district' => 'Al Rawdah',
        'city' => 'Jeddah',
        'postal_code' => '23434',
        'country_code' => 'SA',
    ],
    'invoice' => [
        'number' => 'INV-2026-0001',
        'uuid' => InvoiceUuid::generate(),       // v4, generated once and stored
        'issue_date' => '2026-12-29',
        'issue_time' => '18:30:00Z',
        'supply_date' => '2026-12-29',           // required for standard invoices
        'type_code' => '388',
        'type_name' => '0100000',
        'currency_code' => 'SAR',
    ],
    'chain' => InvoiceChain::first()->toArray(),
    'totals' => [
        'subtotal' => '1000.00',
        'discount_amount' => '0.00',
        'tax_amount' => '150.00',
        'total_amount' => '1150.00',
    ],
    'lines' => [[
        'name' => 'Consulting service',
        'quantity' => '1.00',
        'unit_price' => '1000.00',
        'discount_amount' => '0.00',
        'tax_percentage' => '15.00',
        'tax_amount' => '150.00',
        'line_total' => '1000.00',
        'tax_category' => 'S',
    ]],
];

$xml = (new InvoiceBuilder())->build(InvoiceData::fromArray($values));
```

`InvoiceBuilder::build()` runs the local validator first and throws on inconsistent input.

### Payment means and units

Every document carries `cac:PaymentMeans/cbc:PaymentMeansCode`. The default is `30` (credit transfer), the usual case for a B2B tax invoice; set `invoice.payment_means_code` to another UN/CEFACT 4461 code such as `10` for cash. ZATCA's BR-49 rejects a standard invoice without it, so it is never optional here.

Each line carries `unit_code`, defaulting to `PCE` (pieces). Use the UN/ECE code that fits the line, for example `HUR` for hours, `KGM` for kilograms or `MTQ` for cubic metres.

### Simplified tax invoice

Same array, three changes: `type_name` is `0200000`, `supply_date` can be omitted, and the buyer block can be empty for a walk-in customer. The builder still emits `cac:AccountingCustomerParty`, so supply a buyer name to avoid an empty `cbc:RegistrationName` element.

```php
$values['invoice']['type_name'] = '0200000';
$values['buyer'] = ['name' => 'Walk-in customer', 'country_code' => 'SA'];
$simplifiedXml = (new InvoiceBuilder())->build(InvoiceData::fromArray($values));
```

Simplified invoices are reported, not cleared. The QR must carry tag 9 (the certificate signature) and it must be printed on the receipt.

### Credit and debit notes

A note has the same document shape with a different type code and a reference to the invoice it corrects. ZATCA expects positive amounts on notes; the type code carries the direction.

```php
$values['invoice']['billing_reference'] = 'INV-2026-0001'; // the corrected invoice number

$creditXml = (new InvoiceBuilder())->creditNote(InvoiceData::fromArray($values)); // 381
$debitXml  = (new InvoiceBuilder())->debitNote(InvoiceData::fromArray($values));  // 383
```

`billing_reference` is required for both, and the builder throws `BR-KSA-56` without it. The subtype still comes from `type_name`, so a standard credit note uses `0100000` and a simplified one uses `0200000`. Notes are signed, cleared or reported exactly like invoices, through the same `InvoiceSigner` and the same client calls.

ZATCA's compliance checks require an invoice, a debit note and a credit note for every invoice type declared in the CSR, so a CSR declaring `1100` needs all six documents. These three methods produce them.

### Chain values

```php
$first = InvoiceChain::first();                  // ICV 1 + the documented seed
$next  = new InvoiceChain(2, $previousHash);     // $previousHash = $signed->hash of the last invoice
```

Allocate `icv` and `previous_hash` in one transaction per EGS stream, and persist them together with the UUID before you submit. Rebuilding the XML must reuse the same values.

## Signing and QR

```php
use Ahmedgamal\Zatca\Signing\InvoiceSigner;

$signed = (new InvoiceSigner())->sign($xml, $certificatePemOrToken, $privateKeyPem);

$signed->xml;   // signed UBL XML, store these exact bytes
$signed->hash;  // base64 SHA-256, this is the next invoice's PIH
$signed->qr;    // base64 TLV payload
$signed->stamp; // base64 ECDSA signature, QR tag 7
$signed->uuid;

$request = $signed->toRequest(); // wire payload: base64 XML, hash, uuid
```

- The key must be EC `secp256k1` and must match the certificate. The production CSID requires the same key as the CSR.
- The certificate can be PEM, raw base64 or ZATCA's wrapped token encoding. Authentication always uses the exact raw token, never the normalized certificate.
- Store the signed XML exactly as returned. Re-serializing or pretty-printing it changes the hash, and ZATCA recomputes the hash from the submitted bytes.
- Errors throw `DomainException` with a fixed stage name: `xml`, `certificate`, `key_pair`, `xml_signature`, `integrity`. Crypto inputs are not echoed.

Phase 1 QR, for documents that are not integrated with ZATCA yet:

```php
use Ahmedgamal\Zatca\Qr\QrCode;
$phase1 = QrCode::phase1('Example Trading Co', '311111111111113', '2026-12-29T18:30:00Z', '1150.00', '150.00');
```

TLV rules the package enforces: one-byte tag and one-byte length, so a value over 255 bytes is rejected; canonical base64; ascending unique tags. Tags 6 and 7 carry base64 text, tag 8 carries raw DER public key bytes, tag 9 carries raw certificate signature bytes and appears only on simplified invoices.

## Sending

```php
use Ahmedgamal\Zatca\Api\ZatcaClient;

$client = app(ZatcaClient::class);

// Standard invoice: clearance, before the invoice reaches the customer
$clearance = $client->clearance($signed->toRequest(), $productionCredentials);
if ($clearance->accepted) {
    $clearedXml = base64_decode($clearance->clearedInvoice, true); // ZATCA's stamped XML, this is what you send to the buyer
}

// Simplified invoice: reporting, within 24 hours of issue
$reporting = $client->reporting($signed->toRequest(), $productionCredentials);
$reporting->accepted;
```

Requests carry `Authorization: Basic base64(rawToken:secret)`, `Accept-Version: V2` and `Accept-Language: en`; clearance adds `Clearance-Status: 1` and reporting adds `0`. The compliance invoice check sends `Accept-Version: v2` only. Bodies are `invoiceHash`, `uuid` and base64 `invoice`.

## Reading responses

`InvoiceResponse` separates three things: `received` (a parseable verdict came back), `accepted` (the operation succeeded), and `status` (`PASS`, `WARNING`, `FAIL`, `UNKNOWN`).

| Condition | `reason` | What it means |
| --- | --- | --- |
| HTTP 401 | `auth_failed` | Token or secret rejected, or credentials from another environment. |
| HTTP 403 | `forbidden` | Credential valid, operation not permitted. |
| HTTP 406 | `invalid_version_header` | `Accept-Version` missing or wrong. |
| HTTP 409 | `conflict` | Conflict, reconcile before resubmitting. |
| HTTP 429 | `rate_limited` | Throttled, no automatic retry. |
| HTTP 5xx | `server_error` | ZATCA side failure. |
| Connection error | `request_failed` with `errorCategory = network_timeout` | No verdict. The invoice may or may not have been recorded. |
| HTTP 303 | `wrong_document_type` | Wrong endpoint for the document type: standard invoice sent to reporting, or simplified to clearance. |
| HTTP 400 with validation errors | `received = true`, `accepted = false`, `FAIL` | Validation rejected it. Codes are in `messages`. |
| Unusable body | `unknown_response` | No acceptance can be inferred. |

Validation codes are preserved as ZATCA sends them (`BR-KSA-37`, `Missing-QR-Code`, `Invalid-UUID`, and so on). Read `code`, `category`, `severity` and `message` on each `ValidationMessage`. Nothing is translated into an invented dictionary, and unknown codes stay visible.

A compliance `PASS` is a compliance check, not an acceptance. Clearance needs `clearanceStatus = CLEARED` and a usable cleared XML. Reporting needs `reportingStatus = REPORTED`. Validation `PASS` alone is not enough, and the parser enforces that.

## Troubleshooting

**401 on the first call.** Check three things: the token is the exact `binarySecurityToken` (it must not contain a colon), the secret belongs to that token, and the base URL matches the environment the CSID was issued in.

**404 on every call.** The base URL is missing the environment prefix. Use the full roots in the Environments table.

**406 `invalid_version_header`.** `Accept-Version` did not reach ZATCA. Do not strip headers in a proxy or a custom HTTP client.

**BR-49 on a standard invoice.** The builder always emits `cbc:PaymentMeansCode`, so a BR-49 from ZATCA means the XML was edited after `build()` or assembled by hand. Sign what the builder returns.

**BR-KSA-15 on a standard invoice.** `supply_date` is required and the builder throws before signing, so a remote BR-KSA-15 means the date was dropped downstream.

**BR-KSA-37, BR-KSA-64, BR-KSA-66, BR-KSA-67.** Now rejected locally with the rule name in the message: building number 4 digits, additional number 4 digits, seller postal code 5 digits, buyer postal code 5 digits when the country is `SA`.

**BR-KSA-40, BR-KSA-44, BR-KSA-14.** Also local: VAT number 15 digits starting and ending with `3`, and identification numbers alphanumeric only.

**`ZATCA invoice signing failed [certificate]`.** The stored certificate is not a certificate: truncated token, PEM with the wrong headers, or a secret pasted instead of the token. The package accepts PEM, raw base64 and the wrapped token encoding, and nothing else.

**`ZATCA invoice signing failed [key_pair]`.** The key is not `secp256k1`, or it does not belong to the certificate. The production CSID must be used with the CSR key, not with a new one.

**`ZATCA invoice signing failed [integrity]`.** The XML changed between hashing and signing, usually because the string was modified after `sign()` returned. Any edit, including a payment means insert, must happen before signing.

**QR problems.** Tags 6 and 7 are base64 text, tag 8 is raw DER, tag 9 exists only on simplified invoices. A decoder that expects raw 32 bytes for tag 6 will show garbage; that is the wire format ZATCA implementations use, not a bug. If `Tlv` throws about a value over 255 bytes, the seller name or an amount is too long for a one-byte length field.

**Duplicate UUID or duplicate ICV.** ZATCA rejects a repeated UUID or a repeated counter in a chain. Generate the UUID once, allocate the ICV once, persist both before submitting, and never regenerate them on a retry.

**Invoice rejected with a code you do not recognize.** Keep the code and the message, they are ZATCA's own text. `messages` is the full list, `errors()` and `warnings()` are filtered views.

**Clock and timezone.** `issue_time` must be UTC with a trailing `Z`, and the QR timestamp is built from `issue_date` and `issue_time`, so a server on the wrong timezone produces a timestamp that does not match the invoice. Set the app timezone correctly and convert to UTC explicitly.

**`ZATCA API is disabled` although the env var is set.** The check is strict: `ZATCA_API_ENABLED` must be `true`, not `1` and not `"yes"`.

**CSR rejected for the organizational unit.** If the 11th digit of the VAT number is `1`, ZATCA expects a 10-digit organizational unit (branch) number. Use digits, not a branch name.

**Timeout on clearance.** Do not resubmit with a new UUID. Query or resubmit the same signed document, because a second document is a second invoice.

## Tests

The suite fakes every HTTP call with `Http::fake()` and `Http::preventStrayRequests()`, recomputes the invoice hash independently, verifies the EC stamp with OpenSSL, and inspects the embedded certificate and QR. Keys and certificates are generated in memory and never committed.

`SchemaTest` validates signed standard, simplified, credit and debit documents against the official UBL 2.1 schema. The schema is not committed: CI downloads it into `tests/Fixtures/ubl` before running the suite, and the test skips when it is absent. `KsaRulesTest` covers the rules that can be checked locally (BR-49, BR-KSA-15, BR-KSA-56, BR-KSA-14, BR-KSA-37/40/44/63/64/65/66/67), the 303 mapping and the redaction of signed results.

CI runs PHP 8.2, 8.3 and 8.4, plus a separate Laravel 13 job. ZATCA's Schematron and SDK are still not run, and nothing here has been submitted to a live ZATCA environment.

```bash
composer install
composer test
composer format:check
php examples/demo.php
```

## Limits you own as the integrator

- Tax classification, VAT category, exemption reasons and the legal validity of the invoice.
- Invoice numbering, ICV allocation, the hash chain, and locking around them.
- Credential storage, encryption, rotation and access control.
- Deciding between clearance and reporting for each document, and the 24-hour reporting window.
- Retry and reconciliation after an uncertain response.
- Printing the QR on simplified invoices.

## Author

Ahmed Gamal

- GitHub: https://github.com/ahmed-gamal-dev
- LinkedIn: https://www.linkedin.com/in/wzcoder/
- Packagist: https://packagist.org/packages/ahmedgamal/laravel-zatca

## References

- ZATCA e-invoicing portal: https://zatca.gov.sa/en/E-Invoicing
- XML Implementation Standard (UBL mapping and rules): https://zatca.gov.sa/ar/E-Invoicing/SystemsDevelopers/Documents/20220624_ZATCA_Electronic_Invoice_XML_Implementation_Standard_vF.pdf
- Security Features Implementation Standards (QR, hash, stamp): https://zatca.gov.sa/ar/E-Invoicing/SystemsDevelopers/Documents/20220624_ZATCA_Electronic_Invoice_Security_Features_Implementation_Standards.pdf
- Developer Portal Manual (API walkthrough): https://zatca.gov.sa/en/E-Invoicing/Introduction/Guidelines/Documents/DEVELOPER-PORTAL-MANUAL.pdf

## License

MIT. Third-party notices for the adapted signing helpers are in [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).
