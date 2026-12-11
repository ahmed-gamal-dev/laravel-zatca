<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Tests;

use Ahmedgamal\Zatca\Api\ZatcaClient;
use Ahmedgamal\Zatca\ZatcaConfig;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class ConfigTest extends TestCase
{
    public function test_provider_merges_defaults_binds_client_and_can_publish_configuration(): void
    {
        self::assertFalse(config('zatca.api_enabled'));
        self::assertFalse(config('zatca.production_enabled'));
        self::assertSame('sandbox', app(ZatcaConfig::class)->environment());
        self::assertInstanceOf(ZatcaClient::class, app(ZatcaClient::class));
        self::assertSame(30, app(ZatcaConfig::class)->timeout());
        self::assertSame(10, app(ZatcaConfig::class)->connectTimeout());
        $paths = ServiceProvider::pathsToPublish(null, 'zatca-config');
        self::assertContains(config_path('zatca.php'), array_values($paths));
    }

    #[DataProvider('invalidConfigurations')]
    public function test_invalid_configuration_never_sends_a_request(array $overrides): void
    {
        Http::fake();
        $values = array_replace_recursive(require __DIR__.'/../config/zatca.php', [
            'api_enabled' => true,
            'environments' => ['sandbox' => ['base_url' => 'https://zatca.example.test/api']],
        ], $overrides);
        try {
            (new ZatcaConfig($values))->endpoint('reporting');
            self::fail('Invalid endpoint configuration must fail.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    public static function invalidConfigurations(): array
    {
        return [
            'disabled' => [['api_enabled' => false]],
            'string boolean' => [['api_enabled' => 'false']],
            'unknown environment' => [['environment' => 'not-real']],
            'production gate' => [['environment' => 'production']],
            'blank URL' => [['environments' => ['sandbox' => ['base_url' => '']]]],
            'unencrypted URL' => [['environments' => ['sandbox' => ['base_url' => 'http://zatca.example.test']]]],
            'embedded credentials' => [['environments' => ['sandbox' => ['base_url' => 'https://fake:fake@zatca.example.test']]]],
            'query' => [['environments' => ['sandbox' => ['base_url' => 'https://zatca.example.test?key=fake']]]],
            'absolute path' => [['paths' => ['reporting' => 'https://other.example.test']]],
            'protocol relative path' => [['paths' => ['reporting' => '//other.example.test']]],
            'relative traversal' => [['paths' => ['reporting' => '/../other']]],
        ];
    }

    public function test_environment_specific_endpoints_are_explicit_and_timeouts_are_validated(): void
    {
        $values = require __DIR__.'/../config/zatca.php';
        $values['api_enabled'] = true;
        $values['production_enabled'] = true;
        $values['environment'] = 'production';
        $values['environments']['production']['base_url'] = 'https://production.example.test/core/';
        self::assertSame('https://production.example.test/core/invoices/reporting/single', (new ZatcaConfig($values))->endpoint('reporting'));
        $values['http_timeout'] = 0;
        $this->expectException(InvalidArgumentException::class);
        (new ZatcaConfig($values))->timeout();
    }
}
