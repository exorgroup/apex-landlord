<?php

namespace Apex\Landlord\Core\Settings;

use Apex\Landlord\Core\Contracts\ProvidesSettings;
use Apex\Landlord\Core\Models\PlatformSetting;

/**
 * The package's own settings: the sellable storage pool (StoragePool) and the licence report
 * address (LicenceService), both platform settings the package already reads.
 */
class PlatformSettings implements ProvidesSettings
{
    public function key(): string
    {
        return 'platform';
    }

    public function label(): string
    {
        return 'Platform';
    }

    public function icon(): string
    {
        return 'layers';
    }

    public function description(): ?string
    {
        return 'Storage capacity: the total sellable storage across all tenants (real disk). 0 = unlimited (guard off). '
            .'New storage sales, free signups included, are refused once committed storage would exceed it; operators are emailed at 85%.';
    }

    public function fields(): array
    {
        return [
            ['key' => 'storage_pool_mb', 'label' => 'Sellable storage pool (MB)', 'type' => 'number', 'min' => 0, 'rules' => 'nullable|integer|min:0',
                'help' => 'Keep it at or below your real available disk.'],
            ['key' => 'licence_report_email', 'label' => 'Licence report email', 'type' => 'email', 'rules' => 'nullable|email|max:255',
                'help' => 'Where billing alerts go for a tenant without its own report address. Blank = '.(config('landlord.licence.report_email') ?: 'the operators').'.'],
        ];
    }

    public function values(): array
    {
        return [
            'storage_pool_mb' => (int) PlatformSetting::get('storage_pool_mb', 0),
            'licence_report_email' => PlatformSetting::get('licence_report_email') ?: null,
        ];
    }

    public function rules(): array
    {
        return [
            'storage_pool_mb' => ['nullable', 'integer', 'min:0'],
            'licence_report_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    public function save(array $validated): void
    {
        if (array_key_exists('storage_pool_mb', $validated)) {
            PlatformSetting::set('storage_pool_mb', (int) ($validated['storage_pool_mb'] ?? 0));
        }
        if (array_key_exists('licence_report_email', $validated)) {
            PlatformSetting::set('licence_report_email', (string) ($validated['licence_report_email'] ?? ''));
        }
    }
}
