<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Http\Controllers;

use Ahmedgamal\Zatca\Api\ZatcaClient;
use Ahmedgamal\Zatca\Data\CsrData;
use Ahmedgamal\Zatca\Onboarding\CsrGenerator;
use Ahmedgamal\Zatca\Support\CertificateStore;
use Ahmedgamal\Zatca\Support\SettingsStore;
use Ahmedgamal\Zatca\ZatcaConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class ZatcaApiController
{
    public function __construct(
        private readonly SettingsStore $settings,
        private readonly CertificateStore $certificates,
    ) {}

    public function showSettings(): JsonResponse
    {
        return response()->json([
            'settings' => $this->settings->all(),
            'certificates' => [
                'sandbox' => $this->certificates->inspect('sandbox'),
                'simulation' => $this->certificates->inspect('simulation'),
                'production' => $this->certificates->inspect('production'),
            ],
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate(SettingsStore::validationRules());
        $saved = $this->settings->save($validated);

        return response()->json([
            'message' => 'ZATCA settings saved.',
            'settings' => $saved,
        ]);
    }

    public function onboard(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'environment' => ['required', 'in:sandbox,simulation,production'],
            'otp' => ['required', 'string', 'min:4', 'max:16'],
            'common_name' => ['nullable', 'string', 'max:120'],
            'solution_name' => ['nullable', 'string', 'max:64'],
            'business_category' => ['nullable', 'string', 'max:120'],
        ]);

        $env = (string) $validated['environment'];
        $cfg = $this->settings->all();

        try {
            $vat = $env === 'sandbox'
                ? '399999999900003'
                : (string) ($cfg['vat_number'] ?: '');

            $csrData = new CsrData(
                vatNumber: $vat,
                solutionName: (string) ($validated['solution_name'] ?? 'LaravelZatca'),
                version: '1.2',
                serialNumber: strtoupper($env).'-'.substr(bin2hex(random_bytes(4)), 0, 8),
                commonName: (string) ($validated['common_name'] ?? ('ZATCA-'.strtoupper($env).'-01')),
                organizationName: (string) ($cfg['org_name'] ?: 'Organization'),
                organizationalUnitName: (string) ($cfg['org_unit'] ?: 'Main'),
                countryCode: (string) ($cfg['country_code'] ?: 'SA'),
                registeredAddress: trim(((string) ($cfg['city'] ?: 'Riyadh')).' '.((string) ($cfg['postal_code'] ?: '12345'))),
                businessCategory: (string) ($validated['business_category'] ?? 'General'),
                standard: true,
                simplified: true,
            );

            $csr = (new CsrGenerator)->generate($csrData, $env);
            $configArray = config('zatca', []);
            $configArray['api_enabled'] = true;
            $configArray['environment'] = $env;
            if ($env === 'production') {
                $configArray['production_enabled'] = (bool) ($cfg['production_enabled'] ?? false);
            }

            $client = new ZatcaClient(new ZatcaConfig($configArray));
            $compliance = $client->complianceCsid($csr->csrPem, (string) $validated['otp']);
            if (! $compliance->success) {
                return response()->json([
                    'ok' => false,
                    'stage' => 'compliance_csid',
                    'reason' => $compliance->reason,
                ], 422);
            }

            $production = $client->productionCsid($compliance->requestId(), $compliance->credentials());
            if (! $production->success) {
                return response()->json([
                    'ok' => false,
                    'stage' => 'production_csid',
                    'reason' => $production->reason,
                ], 422);
            }

            $creds = $production->credentials();
            $this->certificates->saveCredentials(
                environment: $env,
                csrPem: $csr->csrPem,
                privateKeyPem: $csr->privateKeyPem,
                certificatePem: $production->certificatePem(),
                rawToken: $creds->rawToken(),
                secret: $creds->secret(),
                complianceCertificatePem: $compliance->certificatePem(),
            );

            return response()->json([
                'ok' => true,
                'environment' => $env,
                'certificate' => $this->certificates->inspect($env),
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'reason' => $e->getMessage(),
            ], 422);
        }
    }

    public function preflight(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'environment' => ['nullable', 'in:sandbox,simulation,production'],
        ]);

        $env = (string) ($validated['environment'] ?? 'production');

        try {
            $result = $this->certificates->preflightLocal($env, $this->settings->all());

            return response()->json($result, $result['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'environment' => $env,
                'reason' => $e->getMessage(),
            ], 422);
        }
    }
}
