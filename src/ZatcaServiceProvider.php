<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca;

use Ahmedgamal\Zatca\Api\ZatcaClient;
use Illuminate\Support\ServiceProvider;

final class ZatcaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/zatca.php', 'zatca');
        $this->app->bind(ZatcaConfig::class, fn ($app) => new ZatcaConfig($app['config']->get('zatca', [])));
        $this->app->bind(ZatcaClient::class, fn ($app) => new ZatcaClient($app->make(ZatcaConfig::class)));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/zatca.php' => config_path('zatca.php')], 'zatca-config');
        }
    }
}
