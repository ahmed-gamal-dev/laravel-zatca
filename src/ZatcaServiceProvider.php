<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca;

use Ahmedgamal\Zatca\Api\ZatcaClient;
use Ahmedgamal\Zatca\Console\InstallUiCommand;
use Ahmedgamal\Zatca\Support\CertificateStore;
use Ahmedgamal\Zatca\Support\SettingsStore;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class ZatcaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/zatca.php', 'zatca');
        $this->app->bind(ZatcaConfig::class, fn ($app) => new ZatcaConfig($app['config']->get('zatca', [])));
        $this->app->bind(ZatcaClient::class, fn ($app) => new ZatcaClient($app->make(ZatcaConfig::class)));

        $this->app->singleton(SettingsStore::class, fn ($app) => new SettingsStore($this->resolveStoragePath($app)));
        $this->app->singleton(CertificateStore::class, fn ($app) => new CertificateStore($this->resolveStoragePath($app)));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'zatca');

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/zatca.php' => config_path('zatca.php')], 'zatca-config');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/zatca')], 'zatca-views');
            $this->commands([InstallUiCommand::class]);
        }

        $gate = trim((string) $this->app['config']->get('zatca.gate', 'manage-zatca-settings'));

        if ((bool) $this->app['config']->get('zatca.ui.enabled', false)) {
            $middleware = $this->withGateMiddleware(
                (array) $this->app['config']->get('zatca.ui.middleware', ['web', 'auth']),
                $gate
            );
            Route::middleware($middleware)
                ->prefix((string) $this->app['config']->get('zatca.ui.prefix', 'zatca'))
                ->name('zatca.ui.')
                ->group(__DIR__.'/../routes/web.php');
        }

        if ((bool) $this->app['config']->get('zatca.api_routes.enabled', false)) {
            $middleware = $this->withGateMiddleware(
                (array) $this->app['config']->get('zatca.api_routes.middleware', ['api', 'auth:sanctum']),
                $gate
            );
            Route::middleware($middleware)
                ->prefix((string) $this->app['config']->get('zatca.api_routes.prefix', 'api/zatca'))
                ->name('zatca.api.')
                ->group(__DIR__.'/../routes/api.php');
        }
    }

    /**
     * @param  array<int, mixed>  $middleware
     * @return list<string>
     */
    private function withGateMiddleware(array $middleware, string $gate): array
    {
        $list = array_values(array_map('strval', $middleware));
        if ($gate !== '' && ! in_array('can:'.$gate, $list, true)) {
            $list[] = 'can:'.$gate;
        }

        return $list;
    }

    private function resolveStoragePath($app): string
    {
        $configured = trim((string) $app['config']->get('zatca.storage_path', ''));

        return $configured !== '' ? $configured : storage_path('app/private/zatca');
    }
}
