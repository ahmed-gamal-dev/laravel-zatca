<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Support\CertificateStore;
use Ahmedgamal\Zatca\Support\SettingsStore;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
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
        $app['config']->set('zatca.gate', 'manage-zatca-settings');
        $app['config']->set('zatca.ui.enabled', true);
        $app['config']->set('zatca.ui.prefix', 'custom-zatca');
        $app['config']->set('zatca.ui.middleware', ['web', 'auth']);
        $app['config']->set('zatca.api_routes.enabled', true);
        $app['config']->set('zatca.api_routes.prefix', 'api/custom-zatca');
        $app['config']->set('zatca.api_routes.middleware', ['api', 'auth']);
    }

    protected function tearDown(): void
    {
        if ($this->tempDir !== '' && is_dir($this->tempDir)) {
            $this->deleteDirectory($this->tempDir);
        }

        parent::tearDown();
    }

    public function test_routes_use_configured_prefixes_and_gate_middleware(): void
    {
        $this->assertTrue(Route::has('zatca.api.settings.show'));
        $this->assertTrue(Route::has('zatca.ui.settings'));

        $uiRoute = Route::getRoutes()->getByName('zatca.ui.settings');
        $apiRoute = Route::getRoutes()->getByName('zatca.api.settings.show');

        $this->assertSame('custom-zatca/settings', $uiRoute->uri());
        $this->assertSame('api/custom-zatca/settings', $apiRoute->uri());
        $this->assertContains('can:manage-zatca-settings', $uiRoute->gatherMiddleware());
        $this->assertContains('can:manage-zatca-settings', $apiRoute->gatherMiddleware());
    }

    public function test_gate_blocks_unauthorized_users_and_allows_authorized_users(): void
    {
        $user = new class extends Authenticatable {};
        $user->id = 1;

        Gate::define('manage-zatca-settings', fn ($u): bool => false);
        $this->actingAs($user)->get('/custom-zatca/settings')->assertForbidden();
        $this->actingAs($user)->getJson('/api/custom-zatca/settings')->assertForbidden();

        Gate::define('manage-zatca-settings', fn ($u): bool => true);
        $this->actingAs($user)->get('/custom-zatca/settings')->assertOk()->assertSee('ZATCA Phase 2');
        $this->actingAs($user)->getJson('/api/custom-zatca/settings')->assertOk();
    }

    public function test_stored_certificate_and_private_key_are_encrypted_at_rest_and_never_rendered(): void
    {
        $user = $this->authorizedUser();
        $store = $this->app->make(CertificateStore::class);
        [$certPem, $keyPem] = $this->makeEcPair();

        $store->saveCredentials('production', 'CSR-DATA', $keyPem, $certPem, 'RAW-TOKEN-123', 'TOP-SECRET-VALUE');

        $dir = $store->envDir('production');
        $rawKeyOnDisk = (string) file_get_contents($dir.'/private.pem');
        $rawCertOnDisk = (string) file_get_contents($dir.'/certificate.pem');
        $rawSecretOnDisk = (string) file_get_contents($dir.'/secret.txt');

        // Verify encrypted at rest (no plaintext PEM or secret on disk)
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', $rawKeyOnDisk);
        $this->assertStringNotContainsString('BEGIN CERTIFICATE', $rawCertOnDisk);
        $this->assertStringNotContainsString('TOP-SECRET-VALUE', $rawSecretOnDisk);

        // Verify Laravel Crypt decrypts back to the exact original material
        $this->assertSame($keyPem, Crypt::decryptString($rawKeyOnDisk));
        $this->assertSame($certPem, Crypt::decryptString($rawCertOnDisk));
        $this->assertSame('TOP-SECRET-VALUE', Crypt::decryptString($rawSecretOnDisk));

        // Verify neither API nor UI ever renders the private key, cert, or secret back
        $apiResp = $this->actingAs($user)->getJson('/api/custom-zatca/settings')->assertOk();
        $apiResp->assertJsonPath('certificates.production.ready', true)
            ->assertJsonPath('certificates.production.encrypted_at_rest', true)
            ->assertJsonPath('certificates.production.key_matches_cert', true);
        $this->assertStringNotContainsString('TOP-SECRET-VALUE', (string) $apiResp->getContent());
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', (string) $apiResp->getContent());
        $this->assertStringNotContainsString('BEGIN CERTIFICATE', (string) $apiResp->getContent());

        $uiResp = $this->actingAs($user)->get('/custom-zatca/settings')->assertOk();
        $this->assertStringNotContainsString('TOP-SECRET-VALUE', (string) $uiResp->getContent());
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', (string) $uiResp->getContent());
        $this->assertStringNotContainsString('BEGIN CERTIFICATE', (string) $uiResp->getContent());
    }

    public function test_enabling_production_requires_explicit_confirmation_phrase(): void
    {
        $user = $this->authorizedUser();
        $basePayload = [
            'enabled' => true,
            'environment' => 'production',
            'api_enabled' => true,
            'production_enabled' => true,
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
        ];

        // Single checkbox / switch without explicit confirmation phrase must fail
        $this->actingAs($user)
            ->putJson('/api/custom-zatca/settings', $basePayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['production_confirmation']);

        // With explicit confirmation phrase it succeeds
        $this->actingAs($user)
            ->putJson('/api/custom-zatca/settings', $basePayload + ['production_confirmation' => 'ENABLE PRODUCTION'])
            ->assertOk()
            ->assertJsonPath('settings.environment', 'production')
            ->assertJsonPath('settings.production_enabled', true);
    }

    public function test_api_local_preflight_verifies_encrypted_key_without_network(): void
    {
        $user = $this->authorizedUser();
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

        $this->actingAs($user)
            ->postJson('/api/custom-zatca/preflight', ['environment' => 'production'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('signature_valid', true)
            ->assertJsonPath('hash_matches', true)
            ->assertJsonPath('tlv_tag_count', 9)
            ->assertJsonPath('submitted_to_zatca', false);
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

    private function authorizedUser(): Authenticatable
    {
        $user = new class extends Authenticatable {};
        $user->id = 1;
        Gate::define('manage-zatca-settings', fn ($u): bool => true);

        return $user;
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

    public function test_settings_store_persists_auto_report_toggles(): void
    {
        $tmp = sys_get_temp_dir().'/zatca-auto-settings-'.bin2hex(random_bytes(4));
        $store = new \Ahmedgamal\Zatca\Support\SettingsStore($tmp);

        $defaults = $store->all();
        $this->assertFalse($defaults['auto_report_pos']);
        $this->assertFalse($defaults['auto_submit_invoices']);

        $saved = $store->save(['auto_report_pos' => true, 'auto_submit_invoices' => true]);
        $this->assertTrue($saved['auto_report_pos']);
        $this->assertTrue($saved['auto_submit_invoices']);

        @unlink($store->path());
        @rmdir($tmp);
    }
}
