<?php

declare(strict_types=1);

// Run from this checkout after `composer install`: php examples/demo.php
// Every identifier is fabricated. Credentials are generated in memory and HTTP is faked.
require dirname(__DIR__).'/vendor/autoload.php';

use Ahmedgamal\Zatca\Api\ResponseParser;
use Ahmedgamal\Zatca\Api\ZatcaClient;
use Ahmedgamal\Zatca\Data\CsrData;
use Ahmedgamal\Zatca\Data\InvoiceData;
use Ahmedgamal\Zatca\Onboarding\CsrGenerator;
use Ahmedgamal\Zatca\Qr\QrCode;
use Ahmedgamal\Zatca\Qr\Tlv;
use Ahmedgamal\Zatca\Signing\CertificateNormalizer;
use Ahmedgamal\Zatca\Signing\InvoiceHash;
use Ahmedgamal\Zatca\Signing\InvoiceSigner;
use Ahmedgamal\Zatca\Signing\XmlDocument;
use Ahmedgamal\Zatca\Xml\InvoiceBuilder;
use Ahmedgamal\Zatca\Xml\InvoiceChain;
use Ahmedgamal\Zatca\Xml\InvoiceUuid;
use Ahmedgamal\Zatca\Xml\InvoiceValidator;
use Ahmedgamal\Zatca\ZatcaConfig;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;

function expectDemo(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

// A minimal independent Laravel container; neither source app is bootstrapped.
$container = new Container;
Container::setInstance($container);
$container->instance('config', new Repository);
$container->instance(Factory::class, new Factory);
Facade::setFacadeApplication($container);
Http::preventStrayRequests();

// Allocate and persist UUID/counter/hash atomically in your own application.
$values = require dirname(__DIR__).'/tests/Fixtures/invoice.php';
$first = InvoiceChain::first();
$values['chain'] = $first->toArray();
$values['invoice']['uuid'] = InvoiceUuid::generate();
$invoice = InvoiceData::fromArray($values);
expectDemo($invoice->toArray() === $values, 'Invoice DTO round trip failed.');
(new InvoiceValidator)->validate($invoice);
$builder = new InvoiceBuilder;
$standardXml = $builder->build($invoice);
$values['invoice']['type_name'] = '0200000';
$simplifiedXml = $builder->build(InvoiceData::fromArray($values));

// Credit and debit notes reuse the same values and name the corrected invoice.
$noteValues = $values;
$noteValues['invoice']['billing_reference'] = 'FAKE-INVOICE-0000';
$creditNoteXml = $builder->creditNote(InvoiceData::fromArray($noteValues));
$debitNoteXml = $builder->debitNote(InvoiceData::fromArray($noteValues));
expectDemo(str_contains($creditNoteXml, '>381</cbc:InvoiceTypeCode>'), 'Credit note type code missing.');
expectDemo(str_contains($debitNoteXml, '>383</cbc:InvoiceTypeCode>'), 'Debit note type code missing.');
expectDemo(str_contains($creditNoteXml, 'FAKE-INVOICE-0000'), 'Credit note billing reference missing.');
expectDemo(XmlDocument::parse($standardXml)->documentElement->localName === 'Invoice', 'Invalid generated XML.');

// This numeric VAT passes shape validation only and identifies no real taxpayer.
$csrData = new CsrData(
    vatNumber: '399999999999993',
    solutionName: 'FAKE-SOLUTION',
    version: 'FAKE-VERSION',
    serialNumber: 'FAKE-SERIAL',
    commonName: 'FAKE-DEVICE',
    organizationName: 'FAKE-ORGANIZATION',
    organizationalUnitName: 'FAKE-UNIT',
    countryCode: 'SA',
    registeredAddress: 'FAKE-ADDRESS',
    businessCategory: 'FAKE-CATEGORY',
);
$generator = new CsrGenerator;
$fresh = $generator->generate($csrData, 'simulation');
$reused = $generator->generate($csrData, 'simulation', $fresh->privateKeyPem);
$oldKey = openssl_pkey_get_details(openssl_pkey_get_private($fresh->privateKeyPem));
$newKey = openssl_pkey_get_details(openssl_pkey_get_private($reused->privateKeyPem));
expectDemo($oldKey['key'] === $newKey['key'], 'Existing CSR key was not reused.');

// A disposable self-signed certificate is for this offline example only.
// Real usage supplies the authority-issued certificate and the original CSR key.
$localCertificate = openssl_csr_sign($reused->csrPem, null, $reused->privateKeyPem, 1, ['digest_alg' => 'sha256']);
expectDemo($localCertificate !== false, 'Disposable certificate generation failed.');
expectDemo(openssl_x509_export($localCertificate, $certificatePem), 'Disposable certificate export failed.');
$rawToken = base64_encode($certificatePem);
expectDemo(CertificateNormalizer::derBase64($rawToken) !== '', 'Certificate normalization failed.');

$signer = new InvoiceSigner;
$standard = $signer->sign($standardXml, $certificatePem, $reused->privateKeyPem);
$simplified = $signer->sign($simplifiedXml, $certificatePem, $reused->privateKeyPem);
expectDemo((new InvoiceHash)->calculate($standard->xml) === $standard->hash, 'Invoice hash verification failed.');
expectDemo($standard->stamp !== '' && $standard->qr !== '' && $standard->uuid !== '', 'Missing signed invoice output.');
$next = new InvoiceChain(2, $standard->hash);
expectDemo($next->toArray()['previous_hash'] === $standard->hash, 'Previous hash was not carried forward.');
$request = $standard->toRequest();

$phase1 = QrCode::phase1('FAKE-SELLER', 'VAT-FAKE-0001', '2030-01-01T10:00:00Z', '207.00', '27.00');
$signedFields = Tlv::decode($simplified->qr);
$phase2 = QrCode::phase2(
    $signedFields[1], $signedFields[2], $signedFields[3], $signedFields[4], $signedFields[5],
    $simplified->hash, $simplified->stamp, $signedFields[8], $signedFields[9],
);
expectDemo(count(Tlv::decode($phase1)) === 5 && count(Tlv::decode($phase2)) === 9, 'QR tag counts do not match the selected phase.');
expectDemo(Tlv::decode(Tlv::encode([1 => 'FAKE-SELLER']))[1] === 'FAKE-SELLER', 'TLV round trip failed.');

$config = require dirname(__DIR__).'/config/zatca.php';
$config['api_enabled'] = true;
$config['environment'] = 'sandbox';
$config['environments']['sandbox']['base_url'] = 'https://zatca.example.test';
$configuration = new ZatcaConfig($config);
expectDemo($configuration->environment() === 'sandbox', 'Wrong example environment.');
expectDemo($configuration->timeout() > 0 && $configuration->connectTimeout() > 0, 'Invalid example timeouts.');
expectDemo($configuration->endpoint('compliance_csid') === 'https://zatca.example.test/compliance', 'Wrong configured endpoint.');

$compliancePayload = ['requestID' => 'FAKE-COMPLIANCE-REQUEST', 'binarySecurityToken' => $rawToken, 'secret' => 'FAKE-COMPLIANCE-SECRET'];
$productionPayload = ['binarySecurityToken' => $rawToken, 'secret' => 'FAKE-PRODUCTION-SECRET'];
Http::fake([
    'https://zatca.example.test/compliance' => Http::response($compliancePayload),
    'https://zatca.example.test/production/csids' => Http::response($productionPayload),
    'https://zatca.example.test/compliance/invoices' => Http::response(['validationResults' => ['status' => 'PASS']]),
    'https://zatca.example.test/invoices/clearance/single' => Http::response(['validationResults' => ['status' => 'PASS'], 'clearanceStatus' => 'CLEARED', 'clearedInvoice' => base64_encode($standard->xml)]),
    'https://zatca.example.test/invoices/reporting/single' => Http::response(['validationResults' => ['status' => 'PASS'], 'reportingStatus' => 'REPORTED']),
]);
$client = new ZatcaClient($configuration);
$compliance = $client->complianceCsid($reused->csrPem, 'FAKE-OTP');
expectDemo($compliance->success && $compliance->certificatePem() !== null && $compliance->credentials() !== null, 'Faked compliance issuance failed.');
$credentials = $compliance->credentials();
expectDemo($credentials->rawToken() === $rawToken && $credentials->secret() === 'FAKE-COMPLIANCE-SECRET', 'CSID credentials were changed.');
$checked = $client->complianceInvoice($request, $credentials);
expectDemo($checked->accepted, 'Faked compliance check failed.');

// Request production credentials only after the required device compliance tests.
// This example fakes the exchange; it does not implement or establish readiness.
$production = $client->productionCsid($compliance->requestId(), $credentials);
expectDemo($production->success && $production->credentials() !== null, 'Faked production exchange failed.');
$cleared = $client->clearance($standard->toRequest(), $production->credentials());
$reported = $client->reporting($simplified->toRequest(), $production->credentials());
expectDemo($cleared->accepted && $cleared->clearedInvoice !== null && $reported->accepted, 'Faked invoice submission failed.');
Http::assertSentCount(5);

// Response parsing retains the authority's codes and separates warnings/errors.
$parser = new ResponseParser;
$failurePayload = json_decode(file_get_contents(dirname(__DIR__).'/tests/Fixtures/validation-error.json'), true, flags: JSON_THROW_ON_ERROR);
$failed = $parser->invoice($failurePayload, 400, 'reporting');
expectDemo($failed->received && ! $failed->accepted && $failed->errors()[0]->code === 'BR-KSA-37', 'Error code parsing failed.');
$warning = $parser->invoice(['status' => 'Accepted with Warnings', 'warnings' => [['code' => 'FAKE-WARNING', 'message' => 'FAKE warning message.']]], 202, 'reporting');
expectDemo($warning->accepted && count($warning->warnings()) === 1, 'Warning parsing failed.');
$safeJson = json_encode([$compliance, $credentials], JSON_THROW_ON_ERROR);
expectDemo(! str_contains($safeJson, 'FAKE-COMPLIANCE-SECRET') && ! str_contains(print_r($compliance, true), $rawToken), 'Sensitive artifacts escaped debug/JSON redaction.');

printf("Built standard, simplified, credit-note and debit-note fake invoices.\n");
printf("Verified payment means, supply date and billing reference rules.\n");
printf("Verified invoice hash, UUID, first/subsequent PIH, stamp and phase 1/2 QR.\n");
printf("Generated fresh/reused-key CSRs and normalized a disposable certificate in memory.\n");
printf("Faked all five API operations; parsed acceptance, warnings and error codes.\n");
printf("HTTP calls intercepted: 5. Network calls: 0. No credentials written.\n");
