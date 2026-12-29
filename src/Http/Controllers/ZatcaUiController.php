<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Http\Controllers;

use Ahmedgamal\Zatca\Support\CertificateStore;
use Ahmedgamal\Zatca\Support\SettingsStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $validated = $request->validate(SettingsStore::validationRules());
        $validated['enabled'] = $request->boolean('enabled');
        $validated['api_enabled'] = $request->boolean('api_enabled');
        $validated['production_enabled'] = $request->boolean('production_enabled');

        $this->settings->save($validated);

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
