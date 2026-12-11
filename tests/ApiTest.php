<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Api\ZatcaClient;
use Ahmedgamal\Zatca\Data\Credentials;
use Ahmedgamal\Zatca\Data\InvoiceRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

final class ApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'zatca.api_enabled' => true,
            'zatca.environment' => 'simulation',
            'zatca.environments.simulation.base_url' => 'https://zatca-api.example.test/simulation',
        ]);
    }

    public function test_compliance_issuance_encodes_the_entire_csr_and_consumes_the_otp_once(): void
    {
        $payload = $this->issuedPayload();
        Http::fake(['*' => Http::response($payload)]);
        $csr = "-----BEGIN CERTIFICATE REQUEST-----\nFAKE-CSR-BODY\n-----END CERTIFICATE REQUEST-----\n";
        $result = app(ZatcaClient::class)->complianceCsid($csr, 'FAKE-OTP');

        self::assertTrue($result->success);
        self::assertSame('FAKE-REQUEST-ID', $result->requestId());
        self::assertSame($payload['binarySecurityToken'], $result->credentials()->rawToken());
        self::assertSame('FAKE-ISSUED-SECRET', $result->credentials()->secret());
        self::assertNotFalse(openssl_x509_read($result->certificatePem()));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://zatca-api.example.test/simulation/compliance'
            && $request->method() === 'POST'
            && $request->data() === ['csr' => base64_encode($csr)]
            && $request->hasHeader('OTP', 'FAKE-OTP')
            && $request->hasHeader('Accept-Version', 'V2')
            && $request->hasHeader('Accept', 'application/json')
            && ! $request->hasHeader('Authorization'));
        Http::assertSentCount(1);
    }

    public function test_production_exchange_uses_the_unchanged_compliance_token_as_basic_auth_username(): void
    {
        $payload = $this->issuedPayload();
        unset($payload['requestID']);
        Http::fake(['*' => Http::response($payload)]);
        $result = app(ZatcaClient::class)->productionCsid('FAKE-COMPLIANCE-REQUEST', new Credentials('FAKE-RAW-TOKEN', 'FAKE-SECRET'));
        self::assertTrue($result->success);
        self::assertNull($result->requestId());
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://zatca-api.example.test/simulation/production/csids'
            && $request->data() === ['compliance_request_id' => 'FAKE-COMPLIANCE-REQUEST']
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('FAKE-RAW-TOKEN:FAKE-SECRET'))
            && $request->hasHeader('Accept-Version', 'V2'));
        Http::assertSentCount(1);
    }

    #[DataProvider('invoiceOperations')]
    public function test_invoice_operations_preserve_the_source_wire_contract(string $method, string $path, string $version, ?string $clearanceStatus): void
    {
        Http::fake(['*' => Http::response(match ($method) {
            'clearance' => ['status' => 'Cleared', 'clearedInvoice' => base64_encode('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2">FAKE-CLEARED-DOCUMENT</Invoice>')],
            'reporting' => ['status' => 'Reported'],
            default => ['validationResults' => ['status' => 'PASS']],
        })]);
        $invoice = $this->invoice();
        $result = app(ZatcaClient::class)->{$method}($invoice, new Credentials('FAKE-RAW-TOKEN', 'FAKE-SECRET'));
        self::assertTrue($result->received);
        self::assertTrue($result->accepted);
        Http::assertSent(function (Request $request) use ($invoice, $path, $version, $clearanceStatus): bool {
            $expected = ['invoiceHash' => $invoice->invoiceHash, 'invoice' => $invoice->signedXmlBase64, 'uuid' => $invoice->uuid];

            return $request->url() === 'https://zatca-api.example.test/simulation'.$path
                && $request->method() === 'POST'
                && $request->data() === $expected
                && $request->hasHeader('Accept-Version', $version)
                && $request->hasHeader('Authorization', 'Basic '.base64_encode('FAKE-RAW-TOKEN:FAKE-SECRET'))
                && $request->hasHeader('Accept-Language', 'en')
                && ($clearanceStatus === null ? ! $request->hasHeader('Clearance-Status') : $request->hasHeader('Clearance-Status', $clearanceStatus));
        });
        Http::assertSentCount(1);
    }

    public static function invoiceOperations(): array
    {
        return [
            ['complianceInvoice', '/compliance/invoices', 'v2', null],
            ['clearance', '/invoices/clearance/single', 'V2', '1'],
            ['reporting', '/invoices/reporting/single', 'V2', '0'],
        ];
    }

    #[DataProvider('configurationGates')]
    public function test_invalid_or_disabled_configuration_never_sends_http(string $key, mixed $value): void
    {
        config([$key => $value]);
        Http::fake();
        try {
            app(ZatcaClient::class)->complianceCsid('FAKE-CSR', 'FAKE-OTP');
            self::fail('Configuration must reject the request.');
        } catch (\InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    public static function configurationGates(): array
    {
        return [
            ['zatca.api_enabled', false],
            ['zatca.environment', 'production'],
            ['zatca.environment', 'unknown'],
            ['zatca.environments.simulation.base_url', ''],
            ['zatca.environments.simulation.base_url', 'http://zatca-api.example.test'],
            ['zatca.environments.simulation.base_url', 'https://user:password@zatca-api.example.test'],
            ['zatca.paths.compliance_csid', 'https://redirect.example.test/'],
            ['zatca.http_timeout', 0],
        ];
    }

    public function test_http_400_validation_verdict_remains_available_without_becoming_a_transport_error(): void
    {
        $fixture = json_decode(file_get_contents(__DIR__.'/Fixtures/validation-error.json'), true, flags: JSON_THROW_ON_ERROR);
        Http::fake(['*' => Http::response($fixture, 400)]);
        $result = app(ZatcaClient::class)->reporting($this->invoice(), new Credentials('FAKE-TOKEN', 'FAKE-SECRET'));
        self::assertTrue($result->received);
        self::assertFalse($result->accepted);
        self::assertSame('FAIL', $result->status);
        self::assertSame('BR-KSA-37', $result->errors()[0]->code);
        self::assertSame(400, $result->httpStatus);
        self::assertNull($result->errorCategory);
        Http::assertSentCount(1);
    }

    public function test_server_echoes_are_redacted_from_messages_without_altering_cleared_xml(): void
    {
        $invoice = $this->invoice();
        $credentials = new Credentials('FAKE-TOKEN-TO-REDACT', 'FAKE-SECRET-TO-REDACT');
        $echo = implode(' ', [$credentials->rawToken(), $credentials->secret(), $invoice->signedXmlBase64, base64_decode($invoice->signedXmlBase64), base64_encode($credentials->rawToken().':'.$credentials->secret())]);
        Http::fake(['*' => Http::response([
            'status' => 'Cleared',
            'clearedInvoice' => $invoice->signedXmlBase64,
            'warningMessages' => [['code' => 'FAKE-CODE-'.$credentials->secret(), 'category' => 'FAKE-CATEGORY-'.$credentials->rawToken(), 'message' => $echo]],
        ])]);
        $result = app(ZatcaClient::class)->clearance($invoice, $credentials);
        self::assertSame($invoice->signedXmlBase64, $result->clearedInvoice);
        self::assertTrue($result->accepted);
        $messages = json_encode($result->messages, JSON_THROW_ON_ERROR);
        foreach ([$credentials->rawToken(), $credentials->secret(), $invoice->signedXmlBase64, base64_decode($invoice->signedXmlBase64)] as $value) {
            self::assertStringNotContainsString($value, $messages);
        }
        self::assertStringContainsString('[REDACTED]', $messages);
    }

    #[DataProvider('httpFailures')]
    public function test_http_failure_categories_do_not_retry_a_submission(int $status, string $category): void
    {
        Http::fake(['*' => Http::response(['status' => 'FAIL'], $status)]);
        $result = app(ZatcaClient::class)->reporting($this->invoice(), new Credentials('FAKE-TOKEN', 'FAKE-SECRET'));
        self::assertFalse($result->received);
        self::assertFalse($result->accepted);
        self::assertSame($category, $result->errorCategory);
        self::assertSame($status, $result->httpStatus);
        Http::assertSentCount(1);
    }

    public static function httpFailures(): array
    {
        return [[401, 'auth_failed'], [403, 'forbidden'], [406, 'invalid_version_header'], [409, 'conflict'], [429, 'rate_limited'], [500, 'server_error'], [503, 'server_error'], [302, 'unknown_response']];
    }

    public function test_network_failure_does_not_leak_transport_details_or_retry(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('FAKE-SENSITIVE-TRANSPORT-DETAILS');
        });
        $result = app(ZatcaClient::class)->reporting($this->invoice(), new Credentials('FAKE-TOKEN', 'FAKE-SECRET'));
        self::assertSame(1, $attempts);
        self::assertFalse($result->accepted);
        self::assertSame('network_timeout', $result->errorCategory);
        self::assertStringNotContainsString('FAKE-SENSITIVE-TRANSPORT-DETAILS', print_r($result, true));
    }

    #[DataProvider('issuanceFailures')]
    public function test_rejected_csids_return_only_safe_metadata(string $code, string $reason): void
    {
        Http::fake(['*' => Http::response(['code' => $code, 'secret' => 'FAKE-SENSITIVE-RESPONSE', 'message' => 'FAKE-SENSITIVE-RESPONSE'], 400)]);
        $result = app(ZatcaClient::class)->productionCsid('FAKE-REQUEST', new Credentials('FAKE-TOKEN', 'FAKE-SECRET'));
        self::assertFalse($result->success);
        self::assertSame($reason, $result->reason);
        self::assertSame($code, $result->code);
        self::assertNull($result->credentials());
        self::assertNull($result->certificatePem());
        self::assertStringNotContainsString('FAKE-SENSITIVE-RESPONSE', json_encode($result));
        Http::assertSentCount(1);
    }

    public static function issuanceFailures(): array
    {
        return [['Invalid-CSR', 'invalid_csr'], ['Missing-ComplianceSteps', 'missing_compliance_steps']];
    }

    public function test_malformed_issuance_never_returns_credentials(): void
    {
        Http::fake(['*' => Http::response(['binarySecurityToken' => 'FAKE-INVALID-CERTIFICATE', 'secret' => 'FAKE-SECRET', 'requestID' => 'FAKE-REQUEST'])]);
        $result = app(ZatcaClient::class)->complianceCsid('FAKE-CSR', 'FAKE-OTP');
        self::assertFalse($result->success);
        self::assertSame('invalid_response', $result->reason);
        self::assertNull($result->credentials());
    }

    public function test_missing_otp_or_request_id_never_sends_http(): void
    {
        Http::fake();
        $client = app(ZatcaClient::class);
        self::assertSame('invalid_otp', $client->complianceCsid('FAKE-CSR', '')->reason);
        self::assertSame('invalid_csr', $client->complianceCsid('', 'FAKE-OTP')->reason);
        self::assertSame('missing_compliance_request_id', $client->productionCsid('', new Credentials('FAKE-TOKEN', 'FAKE-SECRET'))->reason);
        Http::assertNothingSent();
    }

    public function test_credentials_and_issued_results_redact_debug_and_json_and_refuse_serialization(): void
    {
        $payload = $this->issuedPayload();
        Http::fake(['*' => Http::response($payload)]);
        $result = app(ZatcaClient::class)->complianceCsid('FAKE-CSR', 'FAKE-OTP');
        foreach ([$result, $result->credentials()] as $object) {
            self::assertStringNotContainsString('FAKE-ISSUED-SECRET', print_r($object, true));
            self::assertStringNotContainsString('FAKE-ISSUED-SECRET', json_encode($object));
            self::assertStringNotContainsString($payload['binarySecurityToken'], json_encode($object));
            try {
                serialize($object);
                self::fail('Sensitive objects must refuse serialization.');
            } catch (\LogicException) {
                self::assertTrue(true);
            }
        }
    }

    private function invoice(): InvoiceRequest
    {
        return new InvoiceRequest(base64_encode('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2">FAKE-DOCUMENT</Invoice>'), base64_encode(str_repeat("\0", 32)), '00000000-0000-4000-8000-000000000001');
    }

    private function issuedPayload(): array
    {
        // Disposable material is generated in memory; no certificate/key fixture is stored.
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
        $csr = openssl_csr_new(['commonName' => 'FAKE-DEVICE'], $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        openssl_x509_export($certificate, $pem);

        return ['requestID' => 'FAKE-REQUEST-ID', 'binarySecurityToken' => base64_encode($pem), 'secret' => 'FAKE-ISSUED-SECRET'];
    }
}
