<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Api;

use Ahmedgamal\Zatca\Data\Credentials;
use Ahmedgamal\Zatca\Data\CsidResult;
use Ahmedgamal\Zatca\Data\InvoiceResponse;
use Ahmedgamal\Zatca\Data\ValidationMessage;

/** @internal Shared interpretation of the source application's two response vocabularies. */
final class ResponseParser
{
    public function invoice(?array $body, int $httpStatus, string $endpoint): InvoiceResponse
    {
        $body ??= [];
        $messages = $this->messages($body);
        $validation = is_array($body['validationResults'] ?? null) ? $body['validationResults'] : [];
        $reporting = $this->text($body['reportingStatus'] ?? $validation['reportingStatus'] ?? null);
        $clearance = $this->text($body['clearanceStatus'] ?? $validation['clearanceStatus'] ?? null);
        $cleared = $this->text($body['clearedInvoice'] ?? $validation['clearedInvoice'] ?? null);
        if ($httpStatus === 303) {
            // ZATCA answers 303 when a document is sent to the endpoint of the
            // other type: a standard invoice to reporting, or a simplified one
            // to clearance. It is a caller mistake, not an authority verdict.
            return new InvoiceResponse(false, false, 'wrong_document_type', 'UNKNOWN', $messages, $httpStatus, 'wrong_document_type', $reporting, $clearance);
        }
        if (! in_array($httpStatus, [200, 202, 400], true)) {
            return new InvoiceResponse(false, false, 'request_failed', 'UNKNOWN', $messages, $httpStatus, $this->httpCategory($httpStatus), $reporting, $clearance);
        }

        $rawStatus = $this->text($body['status'] ?? null);
        $operationKey = match ($endpoint) {
            'reporting' => 'reportingStatus',
            'clearance' => 'clearanceStatus',
            default => null,
        };
        $operationStatuses = $operationKey === null ? [] : [$body[$operationKey] ?? null, $validation[$operationKey] ?? null];
        $statuses = [
            $this->status($validation['status'] ?? null),
            $this->status($rawStatus),
            ...array_map($this->status(...), $operationStatuses),
        ];
        $status = 'UNKNOWN';
        foreach ($statuses as $candidate) {
            if ($candidate !== 'UNKNOWN') {
                $status = $candidate;
                break;
            }
        }
        $hasErrors = in_array('FAIL', $statuses, true) || in_array('error', array_column($messages, 'severity'), true) || $this->hasEntries($body, $validation, ['errorMessages', 'errors']);
        $hasWarnings = in_array('WARNING', $statuses, true) || in_array('warning', array_column($messages, 'severity'), true) || $this->hasEntries($body, $validation, ['warningMessages', 'warnings']);
        if ($hasErrors) {
            $status = 'FAIL';
        } elseif ($hasWarnings && $status === 'PASS') {
            $status = 'WARNING';
        }
        // A bad request can never become an accepted invoice, even if its body says PASS.
        if ($httpStatus === 400 && in_array($status, ['PASS', 'WARNING'], true)) {
            return new InvoiceResponse(false, false, 'request_failed', 'UNKNOWN', $messages, $httpStatus, 'unknown_response', $reporting, $clearance);
        }
        if ($status === 'UNKNOWN') {
            return new InvoiceResponse(false, false, 'request_failed', 'UNKNOWN', $messages, $httpStatus, 'unknown_response', $reporting, $clearance);
        }

        $accepted = $httpStatus < 300 && in_array($status, ['PASS', 'WARNING'], true);
        // Validation PASS alone is not proof of reporting/clearance. Preserve each operation's status.
        if ($endpoint === 'reporting') {
            $accepted = $accepted && $this->operationAccepted($operationStatuses, $rawStatus, 'REPORTED');
        }
        if ($endpoint === 'clearance') {
            $accepted = $accepted && $this->operationAccepted($operationStatuses, $rawStatus, 'CLEARED');
            if ($accepted && ! $this->validClearedXml($cleared)) {
                return new InvoiceResponse(false, false, 'request_failed', 'UNKNOWN', $messages, $httpStatus, 'unknown_response', $reporting, $clearance);
            }
        }

        return new InvoiceResponse(true, $accepted, 'received', $status, $messages, $httpStatus, null, $reporting, $clearance, $cleared);
    }

    private function operationAccepted(array $operationStatuses, ?string $flatStatus, string $expected): bool
    {
        $affirmative = false;
        foreach ($operationStatuses as $raw) {
            if ($raw === null || is_string($raw) && trim($raw) === '') {
                continue;
            }
            // Every supplied operation status must agree, including nested and top-level values.
            if (! is_string($raw) || strtoupper(trim($raw)) !== $expected) {
                return false;
            }
            $affirmative = true;
        }
        if ($flatStatus !== null) {
            $flat = strtoupper(trim($flatStatus));
            if (! in_array($flat, ['PASS', 'WARNING', $expected, 'ACCEPTED WITH WARNINGS'], true)) {
                return false;
            }
            $affirmative = $affirmative || in_array($flat, [$expected, 'ACCEPTED WITH WARNINGS'], true);
        }

        return $affirmative;
    }

    public function csid(?array $body, int $httpStatus, bool $requireRequestId): CsidResult
    {
        $body ??= [];
        $code = $this->text($body['code'] ?? $body['errorCategory'] ?? null);
        $knownReason = match ($code) {
            'Invalid-CSR' => 'invalid_csr',
            'Missing-ComplianceSteps' => 'missing_compliance_steps',
            default => null,
        };
        if ($httpStatus < 200 || $httpStatus >= 300) {
            return new CsidResult(false, $knownReason ?? 'request_failed', $httpStatus, $knownReason !== null ? $code : null);
        }

        $token = $this->text($body['binarySecurityToken'] ?? null);
        $secret = $this->text($body['secret'] ?? null);
        $requestId = $this->text($body['requestID'] ?? null);
        if (is_int($body['requestID'] ?? null)) {
            $requestId = (string) $body['requestID'];
        }
        $certificatePem = $token === null ? null : $this->certificatePem($token);
        if ($token === null || $secret === null || $certificatePem === null || str_contains($token, ':')
            || ($requireRequestId && $requestId === null)) {
            return new CsidResult(false, 'invalid_response', $httpStatus);
        }

        return new CsidResult(true, 'success', $httpStatus, null, new Credentials($token, $secret), $certificatePem, $requestId);
    }

    /** @return list<ValidationMessage> */
    private function messages(array $body): array
    {
        $validation = is_array($body['validationResults'] ?? null) ? $body['validationResults'] : [];
        $messages = [];
        foreach ([$validation, $body] as $container) {
            foreach (['errorMessages' => 'error', 'warningMessages' => 'warning', 'infoMessages' => 'info', 'errors' => 'error', 'warnings' => 'warning'] as $key => $severity) {
                $entries = $container[$key] ?? [];
                if (is_string($entries) || is_array($entries) && ! array_is_list($entries)) {
                    $entries = [$entries];
                }
                if (! is_array($entries)) {
                    continue;
                }
                foreach ($entries as $entry) {
                    if (is_string($entry)) {
                        $messages[] = new ValidationMessage($severity, null, null, $entry);
                    } elseif (is_array($entry)) {
                        $code = $this->text($entry['code'] ?? null);
                        $declared = [
                            strtolower($this->text($entry['type'] ?? null) ?? ''),
                            strtolower($this->text($entry['status'] ?? null) ?? ''),
                            $severity,
                        ];
                        $entrySeverity = match (true) {
                            in_array('error', $declared, true), in_array('fail', $declared, true) => 'error',
                            in_array('warning', $declared, true) => 'warning',
                            default => 'info',
                        };
                        $message = $this->text($entry['message'] ?? null) ?? $code;
                        if ($message === null && $entrySeverity === 'info') {
                            continue;
                        }
                        $messages[] = new ValidationMessage(
                            $entrySeverity,
                            $this->text($entry['category'] ?? null),
                            $code,
                            $message ?? '',
                        );
                    }
                }
            }
        }

        return $messages;
    }

    private function hasEntries(array $body, array $validation, array $keys): bool
    {
        foreach ([$body, $validation] as $container) {
            foreach ($keys as $key) {
                if (! empty($container[$key])) {
                    return true;
                }
            }
        }

        return false;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function status(mixed $raw): string
    {
        if (! is_string($raw)) {
            return 'UNKNOWN';
        }

        return match (str_replace('_', ' ', strtoupper(trim($raw)))) {
            'PASS', 'REPORTED', 'CLEARED' => 'PASS',
            'WARNING', 'ACCEPTED WITH WARNINGS' => 'WARNING',
            'ERROR', 'FAIL', 'NOT REPORTED', 'NOT CLEARED' => 'FAIL',
            default => 'UNKNOWN',
        };
    }

    private function httpCategory(int $httpStatus): string
    {
        return match (true) {
            $httpStatus === 401 => 'auth_failed',
            $httpStatus === 403 => 'forbidden',
            $httpStatus === 406 => 'invalid_version_header',
            $httpStatus === 409 => 'conflict',
            $httpStatus === 429 => 'rate_limited',
            $httpStatus >= 500 => 'server_error',
            default => 'unknown_response',
        };
    }

    private function validClearedXml(?string $value): bool
    {
        $xml = $value === null ? false : base64_decode($value, true);
        if ($xml === false || trim($xml) === '' || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return false;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new \DOMDocument;

            return $document->loadXML($xml, LIBXML_NONET) && $document->doctype === null && $document->documentElement?->localName === 'Invoice'
                && $document->documentElement->namespaceURI === 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function certificatePem(#[\SensitiveParameter] string $token): ?string
    {
        $candidate = trim($token);
        for ($layer = 0; $layer < 4; $layer++) {
            $body = preg_replace('/-----[^-]+-----|\s+/', '', $candidate);
            $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split((string) $body, 64, "\n")."-----END CERTIFICATE-----\n";
            $certificate = @openssl_x509_read($pem);
            if ($certificate !== false && openssl_x509_export($certificate, $normalized)) {
                return $normalized;
            }
            $decoded = base64_decode((string) $body, true);
            if ($decoded === false || $decoded === '') {
                return null;
            }
            $candidate = $decoded;
        }

        return null;
    }
}
