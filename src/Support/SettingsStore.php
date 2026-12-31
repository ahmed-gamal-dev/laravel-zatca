<?php

declare(strict_types=1);

namespace Ahmedgamal\Zatca\Support;

final class SettingsStore
{
    private const DEFAULTS = [
        'enabled' => true,
        'environment' => 'sandbox',
        'api_enabled' => false,
        'production_enabled' => false,
        'auto_report_pos' => false,
        'auto_submit_invoices' => false,
        'default_invoice_type' => '0200000',
        'default_payment_means' => '30',
        'org_name' => '',
        'org_unit' => 'Main',
        'vat_number' => '',
        'cr_number' => '',
        'street' => '',
        'building_no' => '',
        'district' => '',
        'city' => '',
        'postal_code' => '',
        'country_code' => 'SA',
    ];

    public function __construct(private readonly string $basePath) {}

    public function path(): string
    {
        return rtrim($this->basePath, '/').'/settings.json';
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $file = $this->path();
        if (! is_file($file)) {
            return self::DEFAULTS;
        }

        $decoded = json_decode((string) file_get_contents($file), true);
        if (! is_array($decoded)) {
            return self::DEFAULTS;
        }

        return array_merge(self::DEFAULTS, array_intersect_key($decoded, self::DEFAULTS));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function save(array $values): array
    {
        $dir = dirname($this->path());
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $merged = array_merge($this->all(), array_intersect_key($values, self::DEFAULTS));
        file_put_contents(
            $this->path(),
            json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );
        @chmod($this->path(), 0600);

        return $merged;
    }

    /**
     * @return array<string, mixed>
     */
    public static function validationRules(): array
    {
        return [
            'enabled' => ['sometimes', 'boolean'],
            'environment' => ['required', 'in:sandbox,simulation,production'],
            'api_enabled' => ['sometimes', 'boolean'],
            'production_enabled' => ['sometimes', 'boolean'],
            'auto_report_pos' => ['sometimes', 'boolean'],
            'auto_submit_invoices' => ['sometimes', 'boolean'],
            'default_invoice_type' => ['required', 'in:0100000,0200000'],
            'default_payment_means' => ['required', 'in:1,10,30,42,48'],
            'org_name' => ['required', 'string', 'max:255'],
            'org_unit' => ['required', 'string', 'max:120'],
            'vat_number' => ['required', 'regex:/^3\d{13}3$/'],
            'cr_number' => ['required', 'string', 'max:32'],
            'street' => ['required', 'string', 'max:255'],
            'building_no' => ['required', 'regex:/^\d{4}$/'],
            'district' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'postal_code' => ['required', 'regex:/^\d{5}$/'],
            'country_code' => ['required', 'string', 'size:2'],
        ];
    }
}
