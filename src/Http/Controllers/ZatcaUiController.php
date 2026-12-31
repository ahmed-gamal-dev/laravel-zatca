<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Http\Controllers;

use Ahmedgamal\Zatca\Support\CertificateStore;
use Ahmedgamal\Zatca\Support\SettingsStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

final class ZatcaUiController
{
    public function __construct(
        private readonly SettingsStore $settings,
        private readonly CertificateStore $certificates,
    ) {}

    public function index(): View
    {
        return view('zatca::settings', [
            'settings' => $this->settings->all(),
            'certificates' => [
                'sandbox' => $this->certificates->inspect('sandbox'),
                'simulation' => $this->certificates->inspect('simulation'),
                'production' => $this->certificates->inspect('production'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = SettingsStore::validationRules() + [
            'production_confirmation' => ['nullable', 'string'],
            'certificate_pem' => ['nullable', 'string'],
            'private_key_pem' => ['nullable', 'string'],
            'binary_security_token' => ['nullable', 'string'],
            'secret' => ['nullable', 'string'],
        ];
        $validated = $request->validate($rules);
        $validated['enabled'] = $request->boolean('enabled');
        $validated['api_enabled'] = $request->boolean('api_enabled');
        $validated['production_enabled'] = $request->boolean('production_enabled');
        $validated['auto_report_pos'] = $request->boolean('auto_report_pos');
        $validated['auto_submit_invoices'] = $request->boolean('auto_submit_invoices');

        $current = $this->settings->all();
        $wantsProd = ($validated['environment'] === 'production') || $validated['production_enabled'];
        $alreadyProd = (($current['environment'] ?? 'sandbox') === 'production')
            && ((bool) ($current['production_enabled'] ?? false) === true);

        if ($wantsProd && ! $alreadyProd) {
            $phrase = trim((string) ($validated['production_confirmation'] ?? ''));
            if ($phrase !== ZatcaApiController::PRODUCTION_CONFIRMATION_PHRASE) {
                throw ValidationException::withMessages([
                    'production_confirmation' => ['Enabling production requires explicit confirmation: type "'.ZatcaApiController::PRODUCTION_CONFIRMATION_PHRASE.'".'],
                ]);
            }
        }

        $saved = $this->settings->save($validated);
        $this->certificates->savePartialSecrets(
            environment: (string) $saved['environment'],
            certificatePem: $validated['certificate_pem'] ?? null,
            privateKeyPem: $validated['private_key_pem'] ?? null,
            rawToken: $validated['binary_security_token'] ?? null,
            secret: $validated['secret'] ?? null,
        );

        return back()->with('zatca_success', 'ZATCA settings saved successfully.');
    }

    public function preflight(Request $request): RedirectResponse
    {
        $env = (string) $request->input('environment', 'production');

        try {
            $result = $this->certificates->preflightLocal($env, $this->settings->all());

            return back()->with(
                $result['ok'] ? 'zatca_success' : 'zatca_error',
                $result['ok']
                    ? "Local {$env} preflight passed (signature valid, {$result['tlv_tag_count']} TLV tags, nothing sent to ZATCA)."
                    : "Local {$env} preflight failed."
            );
        } catch (Throwable $e) {
            return back()->with('zatca_error', $e->getMessage());
        }
    }
}
