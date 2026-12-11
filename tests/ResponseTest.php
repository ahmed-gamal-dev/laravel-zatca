<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Api\ResponseParser;
use Ahmedgamal\Zatca\Data\Credentials;
use Ahmedgamal\Zatca\Data\InvoiceRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class ResponseTest extends TestCase
{
    public function test_nested_validation_success_and_single_info_object_are_parsed(): void
    {
        $response = (new ResponseParser)->invoice($this->fixture('validation-pass.json'), 200, 'compliance_invoices');
        self::assertTrue($response->received);
        self::assertTrue($response->accepted);
        self::assertSame('PASS', $response->status);
        self::assertCount(1, $response->messages);
        self::assertSame('info', $response->messages[0]->severity);
        self::assertSame('FAKE-INFO-CODE', $response->messages[0]->code);
    }

    public function test_flat_error_response_preserves_zatca_code_and_category(): void
    {
        $response = (new ResponseParser)->invoice($this->fixture('flat-error.json'), 400, 'reporting');
        self::assertTrue($response->received);
        self::assertFalse($response->accepted);
        self::assertSame('FAIL', $response->status);
        self::assertSame('Missing-QR-Code', $response->errors()[0]->code);
        self::assertSame('QR-Code-Errors', $response->errors()[0]->category);
    }

    public function test_top_level_and_nested_messages_are_preserved_together(): void
    {
        $response = (new ResponseParser)->invoice([
            'validationResults' => ['status' => 'PASS', 'warningMessages' => [['type' => 'WARNING', 'code' => 'FAKE-NESTED', 'message' => 'FAKE nested warning.']]],
            'warningMessages' => [['code' => 'FAKE-TOP', 'message' => 'FAKE top warning.']],
            'warnings' => 'FAKE flat warning.',
            'reportingStatus' => 'REPORTED',
        ], 200, 'reporting');
        self::assertTrue($response->accepted);
        self::assertSame('WARNING', $response->status);
        self::assertCount(3, $response->warnings());
        self::assertSame(['FAKE-NESTED', 'FAKE-TOP', null], array_column($response->warnings(), 'code'));
    }

    public function test_a_single_flat_error_object_is_not_split_into_its_fields(): void
    {
        $response = (new ResponseParser)->invoice(['status' => 'Not Reported', 'errors' => ['code' => 'Seller-Name', 'category' => 'QR-Code-Errors', 'message' => 'FAKE seller mismatch.']], 400, 'reporting');
        self::assertCount(1, $response->errors());
        self::assertSame('Seller-Name', $response->errors()[0]->code);
    }

    public function test_explicit_errors_and_operation_failures_override_validation_pass(): void
    {
        $parser = new ResponseParser;
        $error = $parser->invoice(['validationResults' => ['status' => 'PASS'], 'errors' => [['code' => 'Invalid-UUID', 'message' => 'FAKE mismatch.']], 'reportingStatus' => 'REPORTED'], 200, 'reporting');
        self::assertSame('FAIL', $error->status);
        self::assertFalse($error->accepted);
        $notReported = $parser->invoice(['validationResults' => ['status' => 'PASS'], 'reportingStatus' => 'NOT_REPORTED'], 200, 'reporting');
        self::assertSame('FAIL', $notReported->status);
        self::assertFalse($notReported->accepted);
    }

    #[DataProvider('misplacedErrors')]
    public function test_error_severity_blocks_acceptance_regardless_of_its_message_collection(string $collection, array $entry): void
    {
        $response = (new ResponseParser)->invoice([
            'validationResults' => ['status' => 'PASS', $collection => [$entry]],
            'reportingStatus' => 'REPORTED',
        ], 200, 'reporting');
        self::assertFalse($response->accepted);
        self::assertSame('FAIL', $response->status);
        self::assertCount(1, $response->errors());
    }

    public static function misplacedErrors(): array
    {
        return [
            ['infoMessages', ['type' => 'ERROR', 'code' => 'FAKE-ERROR', 'message' => 'FAKE misplaced error.']],
            ['warningMessages', ['type' => 'ERROR', 'message' => 'FAKE misplaced error.']],
            ['infoMessages', ['type' => 'INFO', 'status' => 'ERROR', 'message' => 'FAKE contradictory severity.']],
            ['infoMessages', ['type' => 'ERROR']],
        ];
    }

    #[DataProvider('conflictingOperationStatuses')]
    public function test_top_level_acceptance_cannot_hide_a_nested_operation_rejection(string $endpoint, string $key, string $accepted, string $rejected): void
    {
        $response = (new ResponseParser)->invoice([
            'validationResults' => ['status' => 'PASS', $key => $rejected],
            $key => $accepted,
            'clearedInvoice' => base64_encode('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>'),
        ], 200, $endpoint);
        self::assertSame('FAIL', $response->status);
        self::assertFalse($response->accepted);
    }

    public static function conflictingOperationStatuses(): array
    {
        return [
            ['reporting', 'reportingStatus', 'REPORTED', 'NOT_REPORTED'],
            ['clearance', 'clearanceStatus', 'CLEARED', 'NOT_CLEARED'],
        ];
    }

    #[DataProvider('wrongOperationStatuses')]
    public function test_the_other_operations_positive_status_cannot_establish_acceptance(string $endpoint, array $body): void
    {
        $body['clearedInvoice'] = base64_encode('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>');
        $response = (new ResponseParser)->invoice($body, 200, $endpoint);
        self::assertFalse($response->accepted);
    }

    public static function wrongOperationStatuses(): array
    {
        return [
            ['reporting', ['validationResults' => ['status' => 'PASS'], 'reportingStatus' => 'CLEARED']],
            ['clearance', ['validationResults' => ['status' => 'PASS'], 'clearanceStatus' => 'REPORTED']],
            ['reporting', ['status' => 'Cleared', 'reportingStatus' => 'REPORTED']],
            ['clearance', ['status' => 'Reported', 'clearanceStatus' => 'CLEARED']],
        ];
    }

    public function test_nested_operation_statuses_from_the_official_walkthrough_are_preserved(): void
    {
        $response = (new ResponseParser)->invoice(['validationResults' => ['status' => 'PASS', 'reportingStatus' => 'REPORTED']], 200, 'reporting');
        self::assertTrue($response->accepted);
        self::assertSame('REPORTED', $response->reportingStatus);
    }

    public function test_validation_pass_does_not_imply_reporting_occurred(): void
    {
        $response = (new ResponseParser)->invoice(['validationResults' => ['status' => 'PASS']], 200, 'reporting');
        self::assertTrue($response->received);
        self::assertFalse($response->accepted);
        self::assertSame('PASS', $response->status);
        self::assertNull($response->reportingStatus);
    }

    #[DataProvider('malformedResponses')]
    public function test_unknown_or_malformed_success_never_becomes_acceptance(?array $body, int $status): void
    {
        $response = (new ResponseParser)->invoice($body, $status, 'compliance_invoices');
        self::assertFalse($response->accepted);
        self::assertFalse($response->received);
        self::assertSame('unknown_response', $response->errorCategory);
    }

    public static function malformedResponses(): array
    {
        return [[null, 200], [[], 200], [['status' => 'unknown-status'], 200], [['status' => ['PASS']], 200], [['validationResults' => 'not-an-object'], 200], [['status' => 'PASS'], 400]];
    }

    public function test_clearance_keeps_returned_xml_separate_and_requires_a_usable_document_for_acceptance(): void
    {
        $parser = new ResponseParser;
        $cleared = base64_encode('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2">FAKE-AUTHORITY-CLEARED-DOCUMENT</Invoice>');
        $accepted = $parser->invoice(['validationResults' => ['status' => 'PASS'], 'clearanceStatus' => 'CLEARED', 'clearedInvoice' => $cleared], 200, 'clearance');
        self::assertTrue($accepted->accepted);
        self::assertSame($cleared, $accepted->clearedInvoice);
        self::assertSame('CLEARED', $accepted->clearanceStatus);
        foreach ([null, 'not-base64', base64_encode('<Invoice>FAKE-WRONG-NAMESPACE</Invoice>'), base64_encode('<not-an-invoice/>'), base64_encode(mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE Invoice [<!ENTITY fake "FAKE">]><Invoice/>', 'UTF-16', 'UTF-8')), base64_encode('<!DOCTYPE Invoice [<!ENTITY fake SYSTEM "file:///FAKE">]><Invoice>&fake;</Invoice>')] as $malformed) {
            $response = $parser->invoice(['status' => 'Cleared', 'clearedInvoice' => $malformed], 200, 'clearance');
            self::assertFalse($response->accepted);
            self::assertSame('unknown_response', $response->errorCategory);
        }
    }

    #[DataProvider('invalidRequests')]
    public function test_wire_request_rejects_invalid_hash_uuid_or_encoding(string $xml, string $hash, string $uuid): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new InvoiceRequest($xml, $hash, $uuid);
    }

    public static function invalidRequests(): array
    {
        $xml = base64_encode('<Invoice>FAKE</Invoice>');
        $hash = base64_encode(str_repeat("\0", 32));
        $uuid = '00000000-0000-4000-8000-000000000001';

        return [['not base64!', $hash, $uuid], [$xml, base64_encode('too short'), $uuid], [$xml, $hash, 'FAKE-INVALID-UUID']];
    }

    public function test_empty_credentials_are_rejected_without_echoing_input(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A raw binarySecurityToken and secret are required.');
        new Credentials('FAKE-RAW-TOKEN', '');
    }

    private function fixture(string $name): array
    {
        return json_decode(file_get_contents(__DIR__.'/Fixtures/'.$name), true, flags: JSON_THROW_ON_ERROR);
    }
}
