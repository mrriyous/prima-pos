<?php

namespace App\Services\Business;

use App\Models\BusinessSetting;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

class BusinessSettingsService
{
    public function current(): BusinessSetting
    {
        return BusinessSetting::current();
    }

    /**
     * @param  array{
     *     name?: string,
     *     address?: string|null,
     *     phone?: string|null,
     *     location_code?: string,
     *     receipt_footer?: string|null
     * }  $data
     */
    public function update(User $actor, array $data): BusinessSetting
    {
        return DB::transaction(function () use ($actor, $data): BusinessSetting {
            $setting = BusinessSetting::query()->lockForUpdate()->orderBy('id')->first()
                ?? BusinessSetting::query()->create([
                    'name' => $data['name'] ?? 'Toko Utama',
                    'location_code' => $data['location_code'] ?? 'UTAMA',
                ]);

            $payload = array_intersect_key($data, array_flip([
                'name',
                'address',
                'phone',
                'location_code',
                'receipt_footer',
            ]));

            if ($payload !== []) {
                $setting->update($payload);
            }

            $context = app(TenantContext::class);
            if (isset($data['name']) && $context->business()) {
                $context->business()->update(['name' => $data['name']]);
            }
            if ($context->location()) {
                $locationPayload = [];
                foreach (['name', 'address', 'phone', 'receipt_footer'] as $key) {
                    if (array_key_exists($key, $data)) {
                        $locationPayload[$key] = $data[$key];
                    }
                }
                if (array_key_exists('location_code', $data)) {
                    $locationPayload['code'] = $data['location_code'];
                }
                $context->location()->update($locationPayload);
            }

            activity()->performedOn($setting)->causedBy($actor)->withProperties([
                'name' => $setting->name,
                'location_code' => $setting->location_code,
            ])->log('Pengaturan bisnis diperbarui');

            return $setting->fresh() ?? $setting;
        });
    }
}
