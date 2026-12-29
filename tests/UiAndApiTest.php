<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Support\CertificateStore;
use Ahmedgamal\Zatca\Support\SettingsStore;
use Illuminate\Support\Facades\Route;

class UiAndApiTest extends TestCase
{
    private string $tempDir = '';

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $this->tempDir = sys_get_temp_dir().'/laravel-zatca-test-'.bin2hex(random_bytes(4));
        mkdir($this->tempDir, 0700, true);

        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('zatca.storage_path', $this->tempDir);
        $app['config']->set('zatca.ui.enabled', true);
        $app['config']->set('zatca.ui.middleware', ['web']);
        $app['config']->set('zatca.api_routes.enabled', true);
        $app['config']->set('zatca.api_routes.middleware', ['api']);
    }

    protected function tearDown(): void
    {
        if ($this->tempDir !== '' && is_dir($this->tempDir)) {
            $this->deleteDirectory($this->tempDir);
        }

        parent::tearDown();
    }

    public function test_api_and_ui_routes_are_registered_when_enabled(): void
    {
        $this->assertTrue(Route::has('zatca.api.settings.show'));
        $this->assertTrue(Route::has('zatca.api.settings.update'));
        $this->assertTrue(Route::has('zatca.api.onboard'));
        $this->assertTrue(Route::has('zatca.api.preflight'));
        $this->assertTrue(Route::has('zatca.ui.settings'));
    }

    public function test_api_settings_get_and_put_validate_ksa_rules_and_redact_secrets(): void
    {
        $store = $this->app->make(CertificateStore::class);
        [$certPem, $keyPem] = $this->makeEcPair();
        $store->saveCredentials('production', 'CSR', $keyPem, $certPem, 'RAW-TOKEN-123', 'TOP-SECRET-VALUE');

        $invalid = $this->putJson('/api/zatca/settings', [
            'environment' => 'sandbox',
            'default_invoice_type' => '0200000',
            'default_payment_means' => '30',
            'org_name' => 'Test Org',
            'org_unit' => 'Main',
            'vat_number' => '12345',
            'cr_number' => '1010010000',
            'street' => 'Main St',
            'building_no' => '12',
            'district' => 'District',
            'city' => 'Riyadh',
            'postal_code' => '123',
            'country_code' => 'SA',
        ]);
        $invalid->assertStatus(422)
            ->assertJsonValidationErrors(['vat_number', 'building_no', 'postal_code']);

        $valid = $this->putJson('/api/zatca/settings', [
            'enabled' => true,
            'environment' => 'sandbox',
            'api_enabled' => true,
            'production_enabled' => false,
            'default_invoice_type' => '0200000',
            'default_payment_means' => '30',
            'org_name' => 'Test Saudi Org',
            'org_unit' => 'Main-ERP',
            'vat_number' => '399999999900003',
            'cr_number' => '1010010000',
            'street' => 'King Fahd Road',
            'building_no' => '2872',
            'district' => 'Al-Olaya',
            'city' => 'Riyadh',
            'postal_code' => '51911',
            'country_code' => 'SA',
        ]);
        $valid->assertOk()->assertJsonPath('settings.vat_number', '399999999900003');

        $show = $this->getJson('/api/zatca/settings');
        $show->assertOk()
            ->assertJsonPath('settings.org_name', 'Test Saudi Org')
            ->assertJsonPath('certificates.production.ready', true)
            ->assertJsonPath('certificates.production.key_matches_cert', true);

        $rawBody = $show->getContent();
        $this->assertStringNotContainsString('TOP-SECRET-VALUE', (string) $rawBody);
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', (string) $rawBody);
    }

    public function test_api_local_preflight_verifies_ecdsa_signature_and_tlv_without_network(): void
    {
        $settings = $this->app->make(SettingsStore::class);
        $settings->save([
            'org_name' => 'Test Saudi Org',
            'vat_number' => '399999999900003',
            'cr_number' => '1010010000',
            'street' => 'King Fahd Road',
            'building_no' => '2872',
            'district' => 'Al-Olaya',
            'city' => 'Riyadh',
            'postal_code' => '51911',
            'country_code' => 'SA',
            'default_payment_means' => '30',
        ]);

        $store = $this->app->make(CertificateStore::class);
        [$certPem, $keyPem] = $this->makeEcPair();
        $store->saveCredentials('production', 'CSR', $keyPem, $certPem, 'RAW-TOKEN', 'SECRET');

        $response = $this->postJson('/api/zatca/preflight', ['environment' => 'production']);
        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('signature_valid', true)
            ->assertJsonPath('hash_matches', true)
            ->assertJsonPath('tlv_tag_count', 9)
            ->assertJsonPath('submitted_to_zatca', false);
    }

    public function test_standalone_blade_settings_ui_renders(): void
    {
        $this->get('/zatca/settings')
            ->assertOk()
            ->assertSee('ZATCA Phase 2');
    }

    public function test_install_ui_command_runs_for_api_and_default_modes(): void
    {
        $this->artisan('zatca:install-ui', ['--api' => true])
            ->expectsOutputToContain('GET  /api/zatca/settings')
            ->assertSuccessful();

        $this->artisan('zatca:install-ui', ['--no-inject' => true])
            ->expectsOutputToContain('Standalone UI URL:')
            ->assertSuccessful();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function makeEcPair(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
        $csr = openssl_csr_new(['commonName' => 'ZATCA-TEST-01'], $key, ['digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($csr, null, $key, 1, ['digest_alg' => 'sha256']);
        $certPem = '';
        $keyPem = '';
        openssl_x509_export($cert, $certPem);
        openssl_pkey_export($key, $keyPem);

        return [$certPem, $keyPem];
    }

    private function deleteDirectory(string $dir): void
    {
        $items = scandir($dir);
        if (! is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.'/'.$item;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
