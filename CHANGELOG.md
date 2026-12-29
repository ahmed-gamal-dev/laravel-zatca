# Changelog

## 1.2.1 - 2026-12-30

- Security hardening for `zatca:install-ui` UI & Headless API:
  - Encrypts stored certificates, private keys, CSRs, tokens, and secrets at rest via Laravel `Crypt` (`APP_KEY`) and makes credential inputs strictly write-only (never rendered back in HTML or JSON).
  - Protects opt-in UI and API routes behind `auth` plus a configurable Gate (`can:manage-zatca-settings` via `zatca.gate`) and configurable route prefixes (`zatca.ui.prefix` / `zatca.api_routes.prefix`), off by default.
  - Requires an explicit `ENABLE PRODUCTION` confirmation phrase in both UI and API to switch to or unlock production (never a single checkbox).
  - Added tests for Gate authorization, encrypted-at-rest storage + non-rendering, and explicit production confirmation.

## 1.2.0 - 2026-12-30

- Added opt-in smart installer command `php artisan zatca:install-ui` (supports `--api`, `--ui`, `--no-inject`) that auto-detects host dashboard Settings or Sidebar (Inertia/Workdo, Filament, Blade) and enables the standalone `/zatca/settings` UI and/or headless JSON API.
- Added opt-in headless JSON API endpoints (`GET/PUT /api/zatca/settings`, `POST /api/zatca/onboard`, `POST /api/zatca/preflight`) for React, Vue, Next.js, and mobile frontends with strict KSA validation and automatic secret redaction.
- Added opt-in standalone Arabic/English Blade settings UI (`/zatca/settings`) and `SettingsStore` / `CertificateStore` helpers.

## 1.1.0 - 2026-12-29

- Standard invoices now carry `cac:PaymentMeans/cbc:PaymentMeansCode`, defaulting to `30` (credit transfer) and overridable per invoice with `invoice.payment_means_code`. ZATCA's BR-49 rejects a standard invoice without it.
- `InvoiceBuilder::creditNote()` and `InvoiceBuilder::debitNote()` build document types 381 and 383 from the same normalized values. `invoice.billing_reference` names the corrected invoice and is required for both (BR-KSA-56).
- `invoice.supply_date` is now required for standard invoices (BR-KSA-15).
- Local format checks for VAT numbers (BR-KSA-40, BR-KSA-44), the seller building number (BR-KSA-37), additional numbers (BR-KSA-64, BR-KSA-65), postal codes (BR-KSA-66, BR-KSA-67) and identification numbers (BR-KSA-14), each naming its rule.
- Per-line `unit_code` selects the UN/ECE unit; `PCE` remains the default.
- A party with no name no longer emits an empty `cbc:RegistrationName`.
- HTTP 303 now reports `wrong_document_type` instead of an unclassified failure.
- `SignedInvoice` refuses serialization and redacts itself in JSON, like the credential results.
- `illuminate/http` and `illuminate/support` accept `^12.0|^13.0`, so the package installs on Laravel 12 and 13.
- Added UBL schema validation and ZATCA business-rule tests to CI.

## 1.0.1 - 2026-12-13

- Package metadata prepared for Packagist: description, keywords, authors, support links and normalized constraints.

## 1.0.0 - 2026-12-13

- Added invoice XML, hashing, EC signing and TLV/base64 QR generation.
- Added ZATCA onboarding, clearance and reporting operations.
