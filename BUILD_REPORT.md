# Extraction report

Extraction target: `/home/ahmed/opensource/laravel-zatca`, branch `codex/extract-zatca`. This standalone target follows the later workspace instruction; it replaces the initially requested nested `packages/laravel-zatca` location. Source applications remain read-only, including their Composer manifests. Nothing was committed, published, deployed, or submitted to ZATCA as part of this extraction.

## Source record

The file map uses these exact roots:

- **A**: `/srv/laravel/account-pro/app`, branch `fix/arabic-permission-labels`, HEAD `a9adee285`.
- **M**: `/srv/laravel/menura/app`, branch `master`, HEAD `3b32cbc`.
- **V**: `A/vendor/salla/zatca`, installed source 3.0.6, reference `3db6192d9d5a6f338642b5005daf51b73d63bf11`.

A supplied the UBL/signing/API/onboarding behavior. M supplied the independent, dependency-free phase-1 TLV implementation; M explicitly has no phase-2 integration. V supplied the called signing/CSR implementation, including its bundled UXML adaptation. Third-party notices and upstream references are retained in `THIRD_PARTY_NOTICES.md`.

A declares PHP `^8.2` and Laravel `^12.0`; those determine the package constraints. M's PHP `^8.3` / Laravel `^13.17` constraints are not claimed as package compatibility. Only its PHP-core TLV logic was reused.

The pre-existing source changes in A's `.env` and `storage/app/cookie_data.csv`, and the source onboarding/documentation files visible in Git status, were left untouched. No source environment, cookie, credential, certificate, private key, OTP, CSID, taxpayer identity, customer record, or invoice record was copied. Test identities and payload text are synthetic; documented protocol identifiers and validation codes are retained.

## Per-file provenance

“New package glue” means newly written packaging, DTO, adapter, example, documentation, or verification code. A reference alongside it identifies the contract it adapts; it does not mean the new implementation was copied verbatim. Generated dependencies, development lockfile, Git metadata, and ignored caches are omitted.

| Package file | Source or origin |
| --- | --- |
| `composer.json` | New package glue; PHP/Laravel constraints from `A/composer.json`; reduced generic dependencies. |
| `.gitignore` | New package glue for credentials, dependencies, local lock/cache, and filesystem metadata. |
| `.env.example` | New package glue matching every environment-backed key in `config/zatca.php`; no source environment values. |
| `LICENSE` | New package MIT license; third-party grants are separately preserved. |
| `THIRD_PARTY_NOTICES.md` | Notices from `V/LICENSE` and `A/vendor/josemmo/uxml/LICENSE`, with dependency reference records. |
| `README.md` | New package usage/configuration/limits documentation, based on the extracted public contracts. |
| `BUILD_REPORT.md` | New extraction provenance and verification record. |
| `phpunit.xml` | New package test configuration. |
| `config/zatca.php` | Adapted configuration concerns from `A/config/zatca.php`; fresh package keys and empty base-URL defaults. |
| `examples/demo.php` | New offline integration example using synthetic inputs and `Http::fake()`. |
| `src/ZatcaServiceProvider.php` | New Laravel bindings, configuration merge/publish, and auto-discovery glue. |
| `src/ZatcaConfig.php` | New configuration value/validation layer; reference `A/config/zatca.php` and source clients' endpoint selection. |
| `src/Xml/InvoiceBuilder.php` | Pure DOM-building portion of `A/app/Services/Zatca/ZatcaXmlService.php`; host extraction/persistence removed. |
| `src/Xml/InvoiceValidator.php` | Adapted pure input/reconciliation checks from `A/app/Services/Zatca/ZatcaXmlValidationService.php`, tightened as listed below. |
| `src/Xml/Decimal.php` | New exact decimal helper replacing float-based arithmetic in the source XML builder/validator. |
| `src/Xml/InvoiceChain.php` | New explicit value object; ICV/PIH contract and first-invoice seed from `A/app/Services/Zatca/ZatcaXmlService.php`. |
| `src/Xml/InvoiceUuid.php` | New standalone UUID helper replacing UUID assignment inside `A/app/Services/Zatca/ZatcaXmlService.php`. |
| `src/Qr/Tlv.php` | Adapted byte-length/tag/base64 algorithm from `M/app/Services/Tax/ZatcaQr.php`; strict decoding/bounds are new. |
| `src/Qr/QrCode.php` | Phase 1 from `M/app/Services/Tax/ZatcaQr.php` and `A/app/Services/Zatca/ZatcaQrService.php`; phase-2 field semantics from `V/src/Helpers/UXML.php::toTagsArray()` and `V/src/Tags/*.php`. |
| `src/Signing/InvoiceHash.php` | Isolated hash exclusion/canonicalization operation from `V/src/Models/InvoiceSign.php` and `V/src/Helpers/UXML.php::getXmlHash()`. |
| `src/Signing/CertificateNormalizer.php` | Signing normalization adapted from `A/app/Services/Zatca/Concerns/ZatcaCertificateHelpers.php`; separated from storage and authentication. |
| `src/Signing/XmlDocument.php` | New safe XML boundary before extracted signing/hash code. |
| `src/Signing/InvoiceSigner.php` | In-memory adapter for the signing operation in `A/app/Services/Zatca/ZatcaInvoiceSigningService.php`; host profile/storage/model/log operations excluded. |
| `src/Onboarding/CsrGenerator.php` | Adapted from `A/app/Services/Zatca/ZatcaCsrService.php`, `A/app/Services/Zatca/ExistingKeyCsrGenerator.php`, and V's CSR configuration. |
| `src/Api/ZatcaClient.php` | Consolidates `A/app/Services/Zatca/ZatcaComplianceClient.php`, `ZatcaProductionCsidClient.php`, `ZatcaInvoiceSubmissionClient.php`, `ZatcaClearanceClient.php`, `ZatcaReportingClient.php`, plus `Concerns/ZatcaCertificateHelpers.php` authentication. |
| `src/Api/ResponseParser.php` | Adapted from `A/app/Services/Zatca/Concerns/ParsesZatcaInvoiceResponse.php`, response handling in the two CSID clients, and certificate helpers. |
| `src/Data/InvoiceData.php` | New explicit input DTO for the normalized array contract in `A/app/Services/Zatca/ZatcaXmlService.php`; replaces model/settings lookup. |
| `src/Data/InvoiceRequest.php` | New DTO replacing the signed XML/hash/UUID argument triples in the source submission clients. |
| `src/Data/SignedInvoice.php` | New result DTO for the source signing result; conversion to an explicit wire request is new. |
| `src/Data/CsrData.php` | New explicit DTO replacing the company-settings inputs in `A/app/Services/Zatca/ZatcaCsrService.php`; CSR field rules also derive from `V/src/Models/CSRRequest.php`. |
| `src/Data/CsrResult.php` | New private-material result DTO replacing arrays/vendor CSR results returned by the source CSR service. |
| `src/Data/Credentials.php` | New credential DTO replacing raw token/secret argument pairs in the source API clients. |
| `src/Data/CsidResult.php` | Adapted result contract from `A/app/Services/Zatca/ComplianceCsidResult.php`, with explicit private accessors. |
| `src/Data/InvoiceResponse.php` | Adapted result contract from `A/app/Services/Zatca/InvoiceSubmissionResult.php`; received/accepted separation is new. |
| `src/Data/ValidationMessage.php` | New typed representation of normalized messages from `A/app/Services/Zatca/Concerns/ParsesZatcaInvoiceResponse.php`. |
| `src/Internal/GenerateCSR.php` | Called configuration/initialization subset of `V/src/GenerateCSR.php`, with cleanup/error handling changes. |
| `src/Internal/Exception/CSRValidationException.php` | `V/src/Exception/CSRValidationException.php`. |
| `src/Internal/Models/CSRRequest.php` | Called CSR request/configuration builder from `V/src/Models/CSRRequest.php`. |
| `src/Internal/Models/InvoiceSign.php` | `V/src/Models/InvoiceSign.php`; QR creation now delegates to package `QrCode`, and unused return state is removed. |
| `src/Internal/Models/Invoice.php` | Called XML/hash/QR result subset of `V/src/Models/Invoice.php`; no credential retention/authentication helpers. |
| `src/Internal/Helpers/Certificate.php` | Called certificate/key/digest/public-key/issuer subset of `V/src/Helpers/Certificate.php`; unused authentication/secret methods excluded. |
| `src/Internal/Helpers/UXML.php` | Called DOM/XPath/serialization subset of `V/src/Helpers/UXML.php`, incorporating bundled josemmo/uxml; tag generation moved to package QR code. |
| `src/Internal/Helpers/UblExtension.php` | `V/src/Helpers/UblExtension.php`, preserving source XAdES template/digest behavior. |
| `tests/TestCase.php` | New Orchestra Testbench setup and global stray-HTTP prevention. |
| `tests/ConfigTest.php` | New provider/config boundary tests; reference `A/tests/Unit/Zatca/ZatcaConfigTest.php` and source environment-routing tests. |
| `tests/XmlTest.php` | Adapted regression scenarios from `A/tests/Unit/Zatca/ZatcaXmlServiceTest.php`, plus new explicit DTO/chain/text/aggregate-discount boundary tests. |
| `tests/SigningTest.php` | Runtime signing scenario from `A/tests/Unit/Zatca/ZatcaXmlServiceTest.php`, plus new independent OpenSSL, DOM-hash, DER, normalization, and rejection checks. |
| `tests/QrTest.php` | Five-field roundtrip contract from `M/tests/Feature/BackOfficeTest.php::test_zatca_qr_and_plan_gates()` and phase-2 semantics from V; independent binary/boundary tests are new. |
| `tests/CsrTest.php` | New tests of extracted CSR configuration/key reuse; reference `A/tests/Feature/Zatca/ZatcaExistingKeyCsrTest.php` and `V/tests/Unit/GenerateCSRTest.php`. |
| `tests/ApiTest.php` | Adapted scenarios from `A/tests/Feature/Zatca/ZatcaComplianceClientTest.php`, `ZatcaProductionCsidClientTest.php`, `ZatcaInvoiceSubmissionClientTest.php`, `ZatcaClearanceClientTest.php`, `ZatcaReportingClientTest.php`, and `ZatcaSecretRedactionTest.php`; extra package boundaries are new. |
| `tests/ResponseTest.php` | Adapted shapes from `A/tests/Unit/Zatca/ParsesZatcaInvoiceResponseTest.php`, plus malformed/contradictory/nested/XML response cases. |
| `tests/Fixtures/invoice.php` | Synthetic normalized fixture shaped from `A/tests/Unit/Zatca/ZatcaXmlServiceTest.php`; all entity/record identifiers and text replaced. |
| `tests/Fixtures/validation-pass.json` | Synthetic response shape from `A/tests/Unit/Zatca/ParsesZatcaInvoiceResponseTest.php`; no real response retained. |
| `tests/Fixtures/validation-error.json` | Same source shape, with fake text/identifiers and retained protocol error codes. |
| `tests/Fixtures/flat-error.json` | Same source's flat error vocabulary, with fake values. |

## Changes beyond namespaces and file moves

1. **Removed application coupling.** No models, migrations, controllers, routes, views, jobs, UI, company-settings helpers, tenancy, filesystem disks, audit logs, profile transitions, or database writes were included. Explicit DTOs/caller-supplied values replace those lookups. Signing and CSID results stay in memory.
2. **Repackaged the dependency boundary.** Laravel provider/discovery, config publishing, composer metadata, documentation, examples, and Testbench support are new. The package targets PHP `^8.2` / Illuminate `^12.0`, with BCMath, DOM, JSON, libxml, mbstring, OpenSSL, phpseclib, and Ramsey UUID declared explicitly.
3. **Selected the called third-party subset.** Direct `salla/zatca` installation introduced unused `robrichards/xmlseclibs ^3.1`; Composer's security gate reported nine advisories and blocked that dependency. The called MIT signing/CSR/UXML subset is included internally instead. QR rendering, tag-class hierarchy, unused credential authentication helpers, vendor fixtures/keys/certificates, and unused dependencies were excluded. No Composer security gate was disabled. Upstream license notices are preserved.
4. **Made configuration explicit.** Base URLs have empty env-backed defaults; no source endpoint/environment values were copied. API and production use are separately disabled by default. Environment names, HTTPS URLs/relative paths, and bounded positive HTTP/connect timeouts are validated before transport. The default environment exists only in config; standalone CSR generation requires an explicit environment.
5. **Separated identity and transport.** Raw issued CSID tokens remain byte-for-byte unchanged for Basic Auth. Signing certificate normalization is separate from authentication. OTP/CSR/credentials are caller supplied; secrets/private artifacts are omitted from debug/JSON output and protected from native serialization. CSID parsing validates certificate material without changing the raw token.
6. **Consolidated HTTP operations.** One client exposes compliance CSID, compliance invoice checking, production CSID, clearance, and reporting. Redirects and automatic retries are disabled. HTTP tests use fakes and reject stray requests. The API does not perform source application logging, checklist updates, invoice status changes, or key rotation.
7. **Corrected clearance request metadata.** Clearance includes `invoiceHash`, `uuid`, and `invoice`, instead of inheriting the source omission of UUID. This follows the [official Developer Portal Manual clearance walkthrough, page 60](https://zatca.gov.sa/en/E-Invoicing/Introduction/Guidelines/Documents/DEVELOPER-PORTAL-MANUAL.pdf#page=60). The manual's older FAQ listing differs; the operational walkthrough determined the implemented wire contract.
8. **Tightened response interpretation.** Received responses and accepted invoices are separate outcomes. Unknown/malformed/contradictory statuses fail closed; explicit errors or negative operation statuses override PASS. Top-level, nested, and flat messages are preserved without the source's 50-message cap. HTTP 400 cannot become an accepted PASS. Reporting/clearance status is checked separately from generic validation. Cleared invoice XML is a separate validated base64/XML result. HTTP 429/all 5xx categories and nested status support were added; credential/XML echoes remain redacted.
9. **Replaced floats with decimal strings.** XML quantities, prices, rates, discounts, VAT, and totals use explicit decimal strings and BCMath. No prices or VAT are recomputed into stored invoice values. Line arithmetic, grouped VAT rounding, header totals, aggregate line allowances, and aggregate pre-discount amounts must reconcile. Unsupported document-discount interpretation is rejected rather than losing header metadata.
10. **Required complete explicit invoice metadata.** Seller address/CRN and standard-buyer name/VAT/address are required. Supported type/currency/tax treatments are explicit. UTC issue date/time, stable UUID, integer ICV, and preceding hash are supplied by the consumer. First/later PIH combinations are validated. Optional dates and optional text are validated too; malformed UTF-8, nonstring text, and forbidden controls are rejected.
11. **Hardened XML boundaries.** UBL root validation and non-network DOM parsing reject malformed documents, DTDs, and entities, including declarations hidden by UTF-16 byte encoding. DOM text-node creation replaces unsafe text-through-`createElement` behavior in the XML builder so ampersands/angle brackets survive without warnings or metadata loss.
12. **Unified QR encoding.** Phase 1 and phase 2 share a bounded byte-based TLV codec. Canonical base64, ascending unique tags 1–9, complete headers/values, and a 255-byte per-value maximum are enforced. Arabic lengths count UTF-8 bytes. Monetary strings normalize without float conversion. Phase-2 tags 6/7 preserve base64 text; 8/9 preserve binary public-key/certificate-signature bytes. Tag 9 is supplied only for simplified invoices.
13. **Added signing integrity boundaries.** PEM/nested token certificate forms normalize for signing; key type, secp256k1 curve, and certificate/key match are checked. XML hash consistency is checked on final signed output. Failures expose fixed stage labels without credential-bearing exception chains. Returned DTOs avoid retaining the private key/certificate object.
14. **Made CSR generation reusable.** Solution name/version/serial/subject fields are supplied explicitly; source-specific product labels and settings fallbacks are gone. OpenSSL configuration metacharacters are rejected. New or reused keys must be secp256k1. Temporary configuration is cleaned up on success/failure; keys/certificates are not persisted by the package.
15. **Replaced source test data.** Fixtures retain payload shape and protocol codes only. Every seller/buyer/address/record identifier is fake. Tests generate disposable keys and self-signed certificates in memory, never copy source cryptographic artifacts, and independently verify stamps, certificate fields, QR bytes, and the final invoice hash.

## Remaining host dependencies

There are no private-app code, model, table, service, helper, route, job, or storage dependencies. Generic declared Laravel/runtime/Composer dependencies remain.

Consumers supply invoice/tax/customer data, complete legal identity/address information, endpoints, OTP, CSID token/secret/certificate, and the matching private key. They own secure storage, atomic ICV/PIH allocation and advancement, UUID persistence, idempotency, submission reconciliation, tenant isolation, authorization, retry policy, and any legal/tax validation. A successful transport response must not be treated as clearance/reporting acceptance without examining the typed result.

## Extraction limits and unverified behavior

- The builder supports SAR ordinary invoice type `388`, standard `0100000` and simplified `0200000`, with explicit positive standard VAT (`S`) or explicitly reasoned outside-scope treatment (`O`). It does not infer zero/exempt treatment, support other currencies/conversion, credit/debit notes, all tax categories, prepayments, or every optional UBL business field.
- Source model/settings extraction, persisted invoice-chain allocation, secure storage, onboarding profiles, automatic sample generation/checklist completion, company activation, and operational invoice status transitions were deliberately not extracted. The public operations can compose the flow, but the package cannot independently certify that all authority onboarding steps are complete.
- Internal signing retains source indentation normalization, the fixed XAdES SignedProperties template, and legacy certificate/SignedProperties digest construction, including base64 encoding of hexadecimal SHA-256 strings. This is an explicit inherited behavior, not a fresh claim of complete XMLDSig/XAdES conformance. Local invoice-hash/stamp tests do not validate every XAdES digest or establish ZATCA acceptance.
- No full ZATCA SDK/XSD/Schematron validation, real certificate-chain trust check, Fatoora compliance/clearance/reporting request, or production verification was performed. Tests cannot establish authority acceptance, live authentication, real TLS behavior, or operational onboarding eligibility.
- QR generation returns TLV/base64 payloads, not rendered images. Oversized single-byte TLV fields fail explicitly. Crypto payload composition does not independently verify supplied ASN.1 structures.
- Source apps were not modified or booted against the package. No source-app path repository/require entry was added after the later read-only instruction. An isolated temporary consumer installed the package through a Composer path repository and booted a real Laravel kernel; provider auto-discovery, configuration, client resolution, and XML generation passed. Integration with the original private applications remains unverified.

## Verification record

Observed local environment: Ubuntu; PHP 8.3.37; Laravel 12.77.0; Orchestra Testbench 10.14.0; PHPUnit 11.5.58; phpseclib 3.0.59. PHP 8.2 remains the declared minimum, not an executed runtime in this record.

- XML/signing/CSR focused verification after extraction fixes: **53 tests, 257 assertions passed** (root-run evidence).
- API/response focused verification: **57 tests, 203 assertions passed** after the final fail-closed response corrections.
- Independent source-vendor probe: final signed XML hash matched a separate DOM canonicalization after exclusions; no stored keys or network activity.
- Final full suite: **165 tests, 533 assertions passed** on both PHP **8.3.37** and **8.4.28**, Laravel **12.77.0**.
- Pint checked **44 PHP files**; strict Composer validation and dependency audit passed with no advisories. The runnable offline example completed **five faked endpoints and zero network calls**.
- Isolated temporary consumer: Composer path installation and actual Laravel-kernel provider/config/client/XML checks passed. No private source application was changed to run this check.
- Complete per-file map check: **55 package files mapped**, excluding ignored dependencies/lock/caches/Git metadata, at report generation. No CI workflow was added; no commit, push, release, or deployment was performed.
- Final API regressions cover conflicting nested statuses, wrong-operation affirmative statuses, explicit message severity in any message container, and strict UBL namespace validation for cleared XML. The full suite above includes these corrections.
- Final scans passed: all **13** env-backed config keys are in both README and `.env.example`; no private-app coupling/client names in code/tests, embedded certificate/private key, or hardcoded authority API root was found. Both source Git status sets exactly match their captured baselines. No source application files changed.
