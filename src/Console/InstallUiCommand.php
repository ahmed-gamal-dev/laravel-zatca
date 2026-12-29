<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Console;

use Illuminate\Console\Command;

final class InstallUiCommand extends Command
{
    protected $signature = 'zatca:install-ui
        {--api : Enable headless JSON API endpoints only (for React/Vue/Next.js/Mobile)}
        {--ui : Enable built-in Blade settings UI at /zatca/settings}
        {--no-inject : Skip automatic sidebar/settings link injection}';

    protected $description = 'Install ZATCA settings UI and/or headless JSON API and auto-detect host dashboard settings or sidebar.';

    public function handle(): int
    {
        $apiOnly = (bool) $this->option('api');
        $uiOnly = (bool) $this->option('ui');
        $enableApi = $apiOnly || ! $uiOnly;
        $enableUi = ! $apiOnly;

        $this->callSilent('vendor:publish', ['--tag' => 'zatca-config']);
        $this->info('Published config/zatca.php.');

        $this->updateEnvFlag('ZATCA_API_ROUTES_ENABLED', $enableApi ? 'true' : 'false');
        $this->updateEnvFlag('ZATCA_UI_ENABLED', $enableUi ? 'true' : 'false');

        if ($apiOnly) {
            $this->info('Headless ZATCA JSON API enabled (ZATCA_API_ROUTES_ENABLED=true):');
            $this->line('  GET  /api/zatca/settings');
            $this->line('  PUT  /api/zatca/settings');
            $this->line('  POST /api/zatca/onboard');
            $this->line('  POST /api/zatca/preflight');

            return self::SUCCESS;
        }

        $detected = $this->detectAndInject((bool) $this->option('no-inject'));
        $this->info('ZATCA UI installation summary: '.$detected);
        $this->line('Standalone UI URL: /'.trim((string) config('zatca.ui.prefix', 'zatca'), '/').'/settings');
        if ($enableApi) {
            $this->line('Headless JSON API: /'.trim((string) config('zatca.api_routes.prefix', 'api/zatca'), '/').'/settings');
        }

        return self::SUCCESS;
    }

    private function detectAndInject(bool $skipInject): string
    {
        // 1. Workdo / Inertia React Settings registry
        $workdoMenu = base_path('resources/js/utils/menus/company-setting.ts');
        if (is_file($workdoMenu)) {
            $content = (string) file_get_contents($workdoMenu);
            if (str_contains($content, 'zatca-settings')) {
                return 'Detected Inertia/React Settings menu (ZATCA Settings already integrated).';
            }

            return 'Detected Inertia/React Settings menu at resources/js/utils/menus/company-setting.ts (ready for ZATCA Settings tab; standalone /zatca/settings also enabled).';
        }

        // 2. Filament Panel
        $filamentDir = app_path('Filament');
        if (is_dir($filamentDir)) {
            return 'Detected Filament panel (app/Filament). Standalone /zatca/settings and JSON API enabled.';
        }

        // 3. Blade Settings or Sidebar auto-injection
        $settingsView = $this->findFirstFile([
            resource_path('views/settings/index.blade.php'),
            resource_path('views/admin/settings.blade.php'),
            resource_path('views/dashboard/settings.blade.php'),
        ]);

        if ($settingsView !== null) {
            if (! $skipInject) {
                $this->injectBladeLink($settingsView, 'settings');
            }

            return 'Detected Blade Settings view ('.basename($settingsView).') and added ZATCA Settings link.';
        }

        $sidebarView = $this->findFirstFile([
            resource_path('views/layouts/sidebar.blade.php'),
            resource_path('views/layouts/partials/sidebar.blade.php'),
            resource_path('views/partials/sidebar.blade.php'),
            resource_path('views/components/sidebar.blade.php'),
        ]);

        if ($sidebarView !== null) {
            if (! $skipInject) {
                $this->injectBladeLink($sidebarView, 'sidebar');
            }

            return 'No Settings view found; detected Blade sidebar ('.basename($sidebarView).') and appended ZATCA Settings link at the bottom.';
        }

        return 'No standard dashboard Settings or Sidebar file detected; standalone /zatca/settings UI and JSON API enabled.';
    }

    /**
     * @param  list<string>  $candidates
     */
    private function findFirstFile(array $candidates): ?string
    {
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function injectBladeLink(string $path, string $location): void
    {
        $content = (string) file_get_contents($path);
        if (str_contains($content, 'zatca.ui.settings') || str_contains($content, '/zatca/settings')) {
            return;
        }

        $snippet = "\n{{-- ZATCA Settings ({$location}) --}}\n"
            .'<a href="{{ url(\'/'.trim((string) config('zatca.ui.prefix', 'zatca'), '/').'/settings\') }}" class="nav-link">ZATCA Settings</a>'."\n";

        if (str_contains($content, '</nav>')) {
            $updated = preg_replace('/<\/nav>/', $snippet.'</nav>', $content, 1);
            if (is_string($updated)) {
                file_put_contents($path, $updated);

                return;
            }
        }

        file_put_contents($path, $content.$snippet);
    }

    private function updateEnvFlag(string $key, string $value): void
    {
        $envPath = base_path('.env');
        if (! is_file($envPath)) {
            return;
        }

        $content = (string) file_get_contents($envPath);
        if (preg_match('/^'.preg_quote($key, '/').'=/m', $content) === 1) {
            $updated = preg_replace('/^'.preg_quote($key, '/').'=.*$/m', "{$key}={$value}", $content, 1);
            if (is_string($updated)) {
                file_put_contents($envPath, $updated);
            }

            return;
        }

        file_put_contents($envPath, rtrim($content, "\n")."\n{$key}={$value}\n");
    }
}
