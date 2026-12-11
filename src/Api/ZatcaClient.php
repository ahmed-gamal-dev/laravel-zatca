<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Api;

use Ahmedgamal\Zatca\Data\Credentials;
use Ahmedgamal\Zatca\Data\CsidResult;
use Ahmedgamal\Zatca\Data\InvoiceRequest;
use Ahmedgamal\Zatca\Data\InvoiceResponse;
use Ahmedgamal\Zatca\ZatcaConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Stateless API operations; the caller owns issuance state, credentials and invoice persistence. */
final class ZatcaClient
{
    public function __construct(private ZatcaConfig $config, private ResponseParser $parser = new ResponseParser) {}

    public function complianceCsid(#[\SensitiveParameter] string $csrPem, #[\SensitiveParameter] string $otp): CsidResult
    {
        $endpoint = $this->config->endpoint('compliance_csid');
        if (trim($otp) === '') {
            return new CsidResult(false, 'invalid_otp');
        }
        if (trim($csrPem) === '') {
            return new CsidResult(false, 'invalid_csr');
        }
        try {
            $response = $this->request(['OTP' => $otp, 'Accept-Version' => 'V2'])
                ->post($endpoint, ['csr' => base64_encode($csrPem)]);
        } catch (ConnectionException) {
            return new CsidResult(false, 'request_failed');
        }

        return $this->parser->csid(is_array($response->json()) ? $response->json() : null, $response->status(), true);
    }

    public function productionCsid(#[\SensitiveParameter] string $complianceRequestId, #[\SensitiveParameter] Credentials $credentials): CsidResult
    {
        $endpoint = $this->config->endpoint('production_csid');
        if (trim($complianceRequestId) === '') {
            return new CsidResult(false, 'missing_compliance_request_id');
        }
        try {
            $response = $this->request($this->authHeaders($credentials))
                ->post($endpoint, ['compliance_request_id' => $complianceRequestId]);
        } catch (ConnectionException) {
            return new CsidResult(false, 'request_failed');
        }

        return $this->parser->csid(is_array($response->json()) ? $response->json() : null, $response->status(), false);
    }

    public function complianceInvoice(InvoiceRequest $invoice, #[\SensitiveParameter] Credentials $credentials): InvoiceResponse
    {
        return $this->submit('compliance_invoices', $invoice, $credentials);
    }

    public function clearance(InvoiceRequest $invoice, #[\SensitiveParameter] Credentials $credentials): InvoiceResponse
    {
        return $this->submit('clearance', $invoice, $credentials);
    }

    public function reporting(InvoiceRequest $invoice, #[\SensitiveParameter] Credentials $credentials): InvoiceResponse
    {
        return $this->submit('reporting', $invoice, $credentials);
    }

    private function submit(string $operation, InvoiceRequest $invoice, #[\SensitiveParameter] Credentials $credentials): InvoiceResponse
    {
        $endpoint = $this->config->endpoint($operation);
        $payload = ['invoiceHash' => $invoice->invoiceHash, 'invoice' => $invoice->signedXmlBase64, 'uuid' => $invoice->uuid];
        $headers = $this->authHeaders($credentials);
        if ($operation === 'compliance_invoices') {
            $headers['Accept-Version'] = 'v2';
        } else {
            $headers['Clearance-Status'] = $operation === 'clearance' ? '1' : '0';
        }
        try {
            $response = $this->request($headers)->post($endpoint, $payload);
        } catch (ConnectionException) {
            return new InvoiceResponse(false, false, 'request_failed', 'UNKNOWN', errorCategory: 'network_timeout');
        }

        $body = is_array($response->json()) ? $this->redactInvoiceResponse($response->json(), $invoice, $credentials) : null;

        return $this->parser->invoice($body, $response->status(), $operation);
    }

    private function redactInvoiceResponse(array $body, InvoiceRequest $invoice, #[\SensitiveParameter] Credentials $credentials): array
    {
        $sensitive = array_filter([
            $credentials->rawToken(),
            $credentials->secret(),
            base64_encode($credentials->rawToken().':'.$credentials->secret()),
            $invoice->signedXmlBase64,
            base64_decode($invoice->signedXmlBase64, true),
        ], static fn ($value): bool => is_string($value) && $value !== '');
        $redact = function (array $values) use (&$redact, $sensitive): array {
            foreach ($values as $key => $value) {
                // The cleared document is a distinct, intentional API output.
                if ($key === 'clearedInvoice') {
                    continue;
                }
                if (is_array($value)) {
                    $values[$key] = $redact($value);
                } elseif (is_string($value)) {
                    $values[$key] = str_replace($sensitive, '[REDACTED]', $value);
                }
            }

            return $values;
        };

        return $redact($body);
    }

    private function request(array $headers): PendingRequest
    {
        // Never replay issuance/submission POSTs or follow a redirect with credentials.
        return Http::acceptJson()->asJson()->withHeaders($headers)
            ->timeout($this->config->timeout())
            ->connectTimeout($this->config->connectTimeout())
            ->withOptions(['allow_redirects' => false]);
    }

    private function authHeaders(#[\SensitiveParameter] Credentials $credentials): array
    {
        return [
            'Authorization' => 'Basic '.base64_encode($credentials->rawToken().':'.$credentials->secret()),
            'Accept-Version' => 'V2',
            'Accept-Language' => 'en',
        ];
    }
}
