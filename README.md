# Laravel ZATCA

`ahmedgamal/laravel-zatca` extracts invoice XML, hashing, EC signing, TLV/base64 QR and ZATCA HTTP operations into a Laravel package. It takes explicit data and returns values; it has no models, database, routes, jobs, UI or credential storage.

Requires PHP `^8.2` and Laravel `^12.0`, matching the phase 2 source application. The pure TLV reference used a newer application runtime, but its extracted algorithm uses no newer PHP or Laravel features. Package namespace: `Ahmedgamal\Zatca\`.

## Install

No registry publication is assumed. In a consuming Laravel application's `composer.json`, add this checkout as a path repository and require it:

```json
{
    "repositories": [
        {"type": "path", "url": "/home/ahmed/opensource/laravel-zatca"}
    ],
    "require": {
        "ahmedgamal/laravel-zatca": "@dev"
    }
}
```

```sh
composer update ahmedgamal/laravel-zatca --with-dependencies
php artisan vendor:publish --tag=zatca-config
```

Laravel discovers `Ahmedgamal\Zatca\ZatcaServiceProvider`. Inject `Api\ZatcaClient` for configured HTTP operations; inject the XML/CSR/signing classes directly for local operations. Source applications are read-only references and were not installed into or modified for this extraction.

To run the complete fake-data example and package tests from this checkout:

```sh
composer install
php examples/demo.php
composer test
composer format:check
```

The [demo](examples/demo.php) exercises every supported operational public API, result accessor and DTO constructor. It generates disposable keys/certificates in memory and fakes every HTTP request. It prints outcomes only. It is a checkout example using development dependencies; it never submits an invoice to ZATCA. The snippets below use its variable names and can also run in a bootstrapped Laravel application.

## Configuration

All API calls default to disabled. Base URLs deliberately have no supplied default; obtain the current origin for your selected environment from the Fatoora portal. No origin or credential is hardcoded in service classes. Only `config/zatca.php` reads environment variables, so Laravel configuration caching works normally.

| Config key | Environment variable | Default | Required | Purpose |
| --- | --- | --- | --- | --- |
| `api_enabled` | `ZATCA_API_ENABLED` | `false` | Must be `true` for HTTP | Master API gate. Local XML/QR/CSR/signing do not need it. |
| `production_enabled` | `ZATCA_PRODUCTION_ENABLED` | `false` | `true` for production HTTP | Additional explicit gate for the production environment. |
| `environment` | `ZATCA_ENV` | `sandbox` | Yes for HTTP | Exactly `sandbox`, `simulation` or `production`. |
| `http_timeout` | `ZATCA_HTTP_TIMEOUT` | `30` | No | Response timeout, integer seconds 1–300. |
| `connect_timeout` | `ZATCA_CONNECT_TIMEOUT` | `10` | No | Connection timeout, integer seconds 1–300. |
| `environments.sandbox.base_url` | `ZATCA_SANDBOX_BASE_URL` | Empty | If sandbox HTTP is enabled | HTTPS API root for sandbox, including the portal path prefix. |
| `environments.simulation.base_url` | `ZATCA_SIMULATION_BASE_URL` | Empty | If simulation HTTP is enabled | HTTPS API root for simulation. |
| `environments.production.base_url` | `ZATCA_PRODUCTION_BASE_URL` | Empty | If production HTTP is enabled | HTTPS API root for production. |
| `paths.compliance_csid` | `ZATCA_COMPLIANCE_CSID_PATH` | `/compliance` | Yes for issuance | Relative compliance certificate issuance path. |
| `paths.compliance_invoices` | `ZATCA_COMPLIANCE_INVOICES_PATH` | `/compliance/invoices` | Yes for compliance checks | Relative compliance invoice validation path. |
| `paths.production_csid` | `ZATCA_PRODUCTION_CSID_PATH` | `/production/csids` | Yes for exchange | Relative production certificate exchange path. |
| `paths.reporting` | `ZATCA_REPORTING_PATH` | `/invoices/reporting/single` | Yes for reporting | Relative invoice reporting path. |
| `paths.clearance` | `ZATCA_CLEARANCE_PATH` | `/invoices/clearance/single` | Yes for clearance | Relative invoice clearance path. |

Blank URLs, unknown environments, credentials embedded in URLs and invalid paths raise `InvalidArgumentException` before HTTP. There are no automatic POST retries or redirects. A timeout is an uncertain submission outcome; the consumer must reconcile it rather than blindly create another invoice.

Configuration can also be supplied explicitly, useful for independent clients:

```php
use Ahmedgamal\Zatca\ZatcaConfig;
use Ahmedgamal\Zatca\Api\ZatcaClient;

$settings = config('zatca');
$settings['api_enabled'] = true;
$settings['environments']['sandbox']['base_url'] = 'https://zatca.example.test/api'; // Fake origin.
$config = new ZatcaConfig($settings);
$config->environment();        // sandbox
$config->endpoint('reporting');
$config->timeout();
$config->connectTimeout();
$client = new ZatcaClient($config);
```

## Phase 1 and phase 2

Phase 1 QR carries five fields: seller, VAT identifier, UTC issue timestamp, gross total and VAT total. Generating that payload requires no signing key or API call.

Phase 2 adds structured XML, invoice hash, signature and onboarding/API integration. Standard invoices use clearance; simplified invoices use reporting. Clearance returns the authority's invoice XML, which should be retained by the consumer. A locally signed standard invoice or a compliance check is not an authority-cleared invoice. See the official [technical guideline](https://zatca.gov.sa/en/E-Invoicing/Introduction/Guidelines/Documents/E-invoicing-Detailed-Technical-Guideline.pdf) and [security standards](https://zatca.gov.sa/en/E-Invoicing/SystemsDevelopers/Pages/Security-Requirements.aspx).

The standalone phase 2 QR composer mirrors the source signer's wire representation: tags 6 and 7 contain base64 **text** for the invoice hash and stamp, while tag 8 contains raw DER public-key bytes. Tag 9 contains raw certificate-signature bytes for simplified invoices. Omit tag 9 for standard invoices. It packages supplied bytes; it does not authenticate a certificate or prove a signature is valid.

```php
use Ahmedgamal\Zatca\Qr\QrCode;
use Ahmedgamal\Zatca\Qr\Tlv;

$phase1 = QrCode::phase1('Fake Seller', 'VAT-FAKE-0001', '2030-01-01T10:00:00Z', '207.00', '27.00');
$tags = Tlv::decode($phase1);
assert(Tlv::encode($tags) === $phase1);

// $signed is generated by the signing example below.
$phase2Tags = Tlv::decode($signed->qr);
$phase2 = QrCode::phase2(
    'Fake Seller & Sons', 'VAT-FAKE-0001', '2030-01-01T10:00:00Z',
    '207.00', '27.00', $signed->hash, $signed->stamp,
    $phase2Tags[8], $phase2Tags[9] ?? null,
);
```

TLV uses one-byte lengths counting UTF-8 bytes, not characters. Values over 255 bytes, invalid base64, duplicate/out-of-order tags and truncated payloads are rejected. Money uses nonnegative decimal strings with at most two decimal places. QR APIs do not render a PNG/SVG or validate taxpayer IDs/date semantics; the consumer owns those checks.

## Invoice DTO, UUID and previous hash

Use explicit normalized sections. Amounts, quantities and rates are decimal strings with at most two decimals and at most 12 integer digits. The supported source contract is SAR ordinary invoices (`388`), explicit standard (`0100000`) or simplified (`0200000`), positive `S` VAT or explicit `O` with zero VAT, `VATEX-SA-OOS` and a taxpayer-supplied reason. The package does not infer exemptions.

```php
use Ahmedgamal\Zatca\Data\InvoiceData;
use Ahmedgamal\Zatca\Xml\InvoiceChain;
use Ahmedgamal\Zatca\Xml\InvoiceUuid;
use Ahmedgamal\Zatca\Xml\InvoiceValidator;
use Ahmedgamal\Zatca\Xml\InvoiceBuilder;

// Complete fake payload included in this checkout; production callers supply their own data.
$values = require __DIR__.'/tests/Fixtures/invoice.php';
$values['invoice']['uuid'] = InvoiceUuid::generate();
$values['chain'] = InvoiceChain::first()->toArray();
$data = InvoiceData::fromArray($values);
$normalized = $data->toArray();
(new InvoiceValidator())->validate($data); // Throws on invalid input.
$xml = (new InvoiceBuilder())->build($data);

// For the following document, load the preceding persisted hash and counter.
$nextChain = new InvoiceChain(2, $signed->hash);
$nextValues = $nextChain->toArray();
```

The first PIH is the documented protocol seed `base64(hex(SHA256("0")))`, exposed as `InvoiceChain::FIRST_PREVIOUS_HASH`; subsequent PIHs are the previous invoice's base64 binary SHA-256 hash. Persist each UUID, counter and PIH once and allocate the chain atomically per EGS stream. Regenerating XML must reuse those values. The package neither queries nor advances a database chain.

`totals.subtotal` is the sum of line net amounts plus line discounts; `totals.discount_amount` is the sum of line discounts. It is not an additional document allowance. Each `line_total` excludes VAT. Header/line/tax-group totals must reconcile. Seller structured address and registration are required; standard buyer name, VAT and address are required. Issue date and time are explicit UTC `Y-m-d` and `H:i:sZ`. To build a simplified invoice, change only the explicit type and supply its appropriate buyer data:

```php
$simplifiedValues = $values;
$simplifiedValues['invoice']['type_name'] = '0200000';
$simplifiedXml = (new InvoiceBuilder())->build(InvoiceData::fromArray($simplifiedValues));
```

These are local structure/presence/amount checks. They do not run official XSD or Schematron rules and do not validate the legal classification, national-address format or VAT registration of the obvious fake fixtures.

## Hash and signing

```php
use Ahmedgamal\Zatca\Signing\InvoiceHash;
use Ahmedgamal\Zatca\Signing\InvoiceSigner;

$hash = (new InvoiceHash())->calculate($xml);
// $certificatePemOrToken and $privateKeyPem are caller-supplied in-memory material.
// For a runnable local-only demonstration, create a disposable self-signed pair:
$testKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
$testCsr = openssl_csr_new(['commonName' => 'Fake Signer'], $testKey, ['digest_alg' => 'sha256']);
$testCertificate = openssl_csr_sign($testCsr, null, $testKey, 1, ['digest_alg' => 'sha256']);
openssl_x509_export($testCertificate, $certificatePemOrToken);
openssl_pkey_export($testKey, $privateKeyPem);
$signed = (new InvoiceSigner())->sign($xml, $certificatePemOrToken, $privateKeyPem);
$signed->xml;
$signed->hash;
$signed->qr;
$signed->stamp; // Base64 EC stamp, also QR tag 7.
$signed->uuid;
$request = $signed->toRequest();
```

Only matching EC `secp256k1` certificate/key pairs are accepted. PEM, raw certificate base64 and the source API's wrapped certificate encodings are normalized for signing; HTTP authentication always uses the exact raw issued token. Signing has no need for the CSID API password. The returned result retains no private key or certificate object. DTD/entity input is rejected. Exceptions expose fixed stage identifiers rather than crypto inputs.

The implementation retains the source signing dependency's canonicalization, XAdES layout and digest conventions in narrowly scoped internal classes. Tests independently recompute the final XML invoice digest, verify the EC stamp with OpenSSL, and inspect the embedded certificate and QR. They do **not** certify complete XMLDSig/XAdES, official C14N 1.1 conformance, official SDK validation or authority acceptance. Validate with the current official tooling and an authorized test environment before production integration. [Third-party notices](THIRD_PARTY_NOTICES.md) describe the preserved MIT code and dependency isolation.

## Onboarding: OTP to production CSID

1. Obtain an OTP through the appropriate Fatoora portal for the EGS/environment. This package does not request an OTP or store one.
2. Generate a CSR and an EC key, or regenerate a CSR using the existing EGS key. Persist the private key securely in the consumer.
3. Exchange the CSR and OTP for a compliance CSID. Persist the raw token, secret, request ID and certificate securely and separately per environment.
4. Sign required compliance documents with the compliance certificate and original key; submit them with `complianceInvoice()`. ZATCA can require standard/simplified invoices plus credit/debit-note samples. This package generates ordinary invoices only; the consumer must provide any additional required samples and track actual outcomes.
5. After those steps succeed, request a production CSID with the compliance request ID and compliance credentials. The production certificate uses the **same original EGS key**. An exchange in sandbox/simulation still produces a test-environment credential, not a production-environment credential.
6. For real clearance/reporting, use the production certificate to sign and production credentials to authenticate, with the matching environment and explicit production gate. The consumer controls activation/readiness; a configuration flag does not prove onboarding completion.

CSR generation is local and takes no app/company setting:

```php
use Ahmedgamal\Zatca\Data\CsrData;
use Ahmedgamal\Zatca\Onboarding\CsrGenerator;

$csrData = new CsrData(
    vatNumber: '399999999999993', // Fabricated test identifier, never a real taxpayer.
    solutionName: 'FakeSolution', version: '0.0-test', serialNumber: 'FAKE-EGS-001',
    commonName: 'Fake Device', organizationName: 'Fake Seller', organizationalUnitName: 'Fake Branch',
    countryCode: 'SA', registeredAddress: 'Fake Address', businessCategory: 'Fake Category',
    standard: true, simplified: true,
);
$csr = (new CsrGenerator())->generate($csrData, 'sandbox');
$csr->csrPem;
$csr->privateKeyPem; // Sensitive: hand directly to secure consumer storage.
$reissued = (new CsrGenerator())->generate($csrData, 'sandbox', $csr->privateKeyPem);
```

CSR fields reject multiline/OpenSSL configuration injection. New/reused keys are validated as secp256k1; temporary public CSR configuration is cleaned up. Debug/JSON output redacts CSR material and credentials, and PHP serialization is refused. Explicit accessors still return sensitive bytes to the caller; do not log them.

Each HTTP operation is explicit:

```php
// All calls in examples/demo.php are Http::fake() responses; use authorized inputs in a real application.
$compliance = $client->complianceCsid($csr->csrPem, 'FAKE-OTP');
if (!$compliance->success) {
    throw new RuntimeException($compliance->reason);
}
$complianceCredentials = $compliance->credentials();
$complianceCertificate = $compliance->certificatePem();
$complianceRequestId = $compliance->requestId();

$complianceSigned = (new InvoiceSigner())->sign($xml, $complianceCertificate, $csr->privateKeyPem);
$check = $client->complianceInvoice($complianceSigned->toRequest(), $complianceCredentials);

// Call only after the consumer has completed all required compliance steps.
$production = $client->productionCsid($complianceRequestId, $complianceCredentials);
$productionCredentials = $production->credentials();
$productionCertificate = $production->certificatePem();
```

The API client preserves both nested `validationResults` and flat `status/warnings/errors` response vocabularies. HTTP 400 is parsed as a validation verdict rather than disguised as a timeout. CSID success requires usable certificate/secret fields (and a request ID for compliance issuance). `Invalid-CSR` and `Missing-ComplianceSteps` remain distinct onboarding outcomes.

For caller-loaded credentials and a caller-loaded signed payload, construct the DTOs directly:

```php
use Ahmedgamal\Zatca\Data\Credentials;
use Ahmedgamal\Zatca\Data\InvoiceRequest;

$credentials = new Credentials('FAKE-RAW-TOKEN', 'FAKE-SECRET');
$credentials->rawToken(); // Sensitive exact issued Basic Auth username in real use.
$credentials->secret();   // Sensitive exact issued Basic Auth password in real use.
$wire = new InvoiceRequest(base64_encode($signed->xml), $signed->hash, $signed->uuid);
```

Clearance for a standard invoice and reporting for a simplified invoice:

```php
$standardSigned = (new InvoiceSigner())->sign($xml, $productionCertificate, $csr->privateKeyPem);
$clearance = $client->clearance($standardSigned->toRequest(), $productionCredentials);
if ($clearance->accepted) {
    $authorityXml = base64_decode($clearance->clearedInvoice, true);
    // Persist the authority-returned XML in private consumer storage.
}

$simplifiedSigned = (new InvoiceSigner())->sign($simplifiedXml, $productionCertificate, $csr->privateKeyPem);
$reporting = $client->reporting($simplifiedSigned->toRequest(), $productionCredentials);
$reporting->received;  // A parseable authority verdict exists.
$reporting->accepted;  // Affirmative operation outcome, no errors, successful HTTP.
$reporting->status;    // PASS, WARNING, FAIL or UNKNOWN.
$reporting->reason;
$reporting->httpStatus;
$reporting->errorCategory;
$reporting->reportingStatus;
$reporting->clearanceStatus;
$reporting->messages;  // ValidationMessage[]: severity, category, code, message.
$reporting->errors();
$reporting->warnings();
```

`received` does not imply `accepted`; validation PASS alone does not prove reporting or clearance. Errors and negative operation statuses override PASS. Clearance acceptance also requires usable returned invoice XML. A compliance PASS is a compliance check only. All three invoice requests include UUID/hash/base64 XML. Basic Auth is exactly `base64(rawToken:secret)` with no additional token encoding. The request shape follows the official [Developer Portal Manual clearance walkthrough, page 60](https://zatca.gov.sa/en/E-Invoicing/Introduction/Guidelines/Documents/DEVELOPER-PORTAL-MANUAL.pdf#page=60); its later FAQ still shows an older two-field clearance payload.

## Mapped errors

| Authority/transport condition | Package result | Meaning |
| --- | --- | --- |
| HTTP `401` | `auth_failed` | Authentication rejected. |
| HTTP `403` | `forbidden` | Credential/operation not permitted. |
| HTTP `406` | `invalid_version_header` | Requested API version not accepted. |
| HTTP `409` | `conflict` | Conflict; reconcile before another submission. |
| HTTP `429` | `rate_limited` | Rate limited; no automatic retry. |
| HTTP `5xx` | `server_error` | Authority/server failure. |
| Connection exception | `network_timeout` on invoice response | No authoritative invoice verdict. CSID result uses `request_failed`. |
| Other HTTP status or unusable invoice response | `unknown_response` | No accepted invoice can be inferred. |
| HTTP `400` plus validation errors | `received=true`, `accepted=false`, `FAIL` | Validation rejected; messages retain returned codes. |
| CSID `Invalid-CSR` | `invalid_csr` | CSR rejected. |
| CSID `Missing-ComplianceSteps` | `missing_compliance_steps` | Required compliance steps incomplete. |
| Empty OTP before request | `invalid_otp` | No HTTP request; not a remote OTP diagnosis. |
| Unusable successful CSID body | `invalid_response` | Certificate/token/secret/request ID validation failed. |
| Other CSID rejection/connection failure | `request_failed` | Preserve HTTP status if received; no success fabricated. |

ZATCA validation codes such as `BR-KSA-37`, `Missing-QR-Code`, `Seller-Name` and `Invalid-UUID` are **preserved**, not translated into an invented exhaustive dictionary. Read each `ValidationMessage`'s `code`, `category`, `severity` and `message`. Unknown codes remain visible. Config/input errors throw before HTTP. Sensitive values echoed in invoice error fields are redacted.

## Verification and limits

Test environment: Ubuntu; PHP 8.3.37 and 8.4.28; Laravel 12.77.0; Orchestra Testbench 10.14.0; PHPUnit 11.5.58; phpseclib 3.0.59. PHP 8.2 compatibility is declared and dependencies resolve against Composer platform 8.2.0, but an actual PHP 8.2 runtime was not available for this run. The final suite passed **165 tests and 533 assertions** on each tested PHP runtime. Pint and strict Composer validation passed, and Composer audit reported no advisories. See [BUILD_REPORT.md](BUILD_REPORT.md) for extraction provenance and check details.

Required extensions: BCMath, DOM, JSON, libxml, mbstring and OpenSSL (with secp256k1 support), plus PHP's normal hash, date, random and Ctype facilities and Laravel's own runtime requirements. cURL is recommended for HTTP; Guzzle may use another supported transport. No shell executable or ZATCA command-line SDK is required by the package.

All HTTP tests use `Http::fake()` and `Http::preventStrayRequests()`. Fixtures reproduce source payload **shapes** using obvious fake values, not live invoices. Keys/certificates used by tests are generated in memory for the test run; none are committed. No source app was booted, migrated, seeded, deployed or sent an HTTP request during verification.

The package does not provide invoice/accounting models, authorization, persistence, atomic counters/hash-chain locks, credential encryption/storage/rotation, automated readiness checklists, OTP portal automation, legal/tax classification, full national-address or VAT validation, E/Z categories, foreign-currency conversion, credit/debit-note XML, QR images, PDF generation, queues, retry/reconciliation workflows, official SDK/XSD/Schematron validation, or a guarantee of ZATCA acceptance. Internal classes marked `@internal` are implementation details, not a stable public API.
