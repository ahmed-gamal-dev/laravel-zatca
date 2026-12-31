<?php

return [
    'api_enabled' => env('ZATCA_API_ENABLED', false),
    'production_enabled' => env('ZATCA_PRODUCTION_ENABLED', false),
    'auto_report_pos' => env('ZATCA_AUTO_REPORT_POS', false),
    'auto_submit_invoices' => env('ZATCA_AUTO_SUBMIT_INVOICES', false),
    'environment' => env('ZATCA_ENV', 'sandbox'),
    'http_timeout' => (int) env('ZATCA_HTTP_TIMEOUT', 30),
    'connect_timeout' => (int) env('ZATCA_CONNECT_TIMEOUT', 10),
    'storage_path' => env('ZATCA_STORAGE_PATH', ''),
    'gate' => env('ZATCA_GATE', 'manage-zatca-settings'),
    'environments' => [
        'sandbox' => ['base_url' => env('ZATCA_SANDBOX_BASE_URL', '')],
        'simulation' => ['base_url' => env('ZATCA_SIMULATION_BASE_URL', '')],
        'production' => ['base_url' => env('ZATCA_PRODUCTION_BASE_URL', '')],
    ],
    'paths' => [
        'compliance_csid' => env('ZATCA_COMPLIANCE_CSID_PATH', '/compliance'),
        'compliance_invoices' => env('ZATCA_COMPLIANCE_INVOICES_PATH', '/compliance/invoices'),
        'production_csid' => env('ZATCA_PRODUCTION_CSID_PATH', '/production/csids'),
        'reporting' => env('ZATCA_REPORTING_PATH', '/invoices/reporting/single'),
        'clearance' => env('ZATCA_CLEARANCE_PATH', '/invoices/clearance/single'),
    ],
    'ui' => [
        'enabled' => env('ZATCA_UI_ENABLED', false),
        'prefix' => env('ZATCA_UI_PREFIX', 'zatca'),
        'middleware' => ['web', 'auth', 'can:manage-zatca-settings'],
    ],
    'api_routes' => [
        'enabled' => env('ZATCA_API_ROUTES_ENABLED', false),
        'prefix' => env('ZATCA_API_ROUTES_PREFIX', 'api/zatca'),
        'middleware' => ['api', 'auth:sanctum', 'can:manage-zatca-settings'],
    ],
];
