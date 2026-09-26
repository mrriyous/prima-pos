<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'business_name' => ['required', 'string', 'max:255'],
            'location_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9]+$/', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => $this->passwordRules(),
        ], [
            'username.regex' => 'Username hanya boleh berisi huruf dan angka, tanpa spasi atau simbol.',
        ])->validate();

        return DB::transaction(function () use ($validated): User {
            $businessName = trim($validated['business_name']);
            $slugBase = Str::slug($businessName) ?: 'bisnis';
            $slug = $slugBase;
            $suffix = 2;
            while (Business::withTrashed()->where('slug', $slug)->exists()) {
                $slug = Str::limit($slugBase, 220, '').'-'.$suffix;
                $suffix++;
            }

            $business = Business::create([
                'name' => $businessName,
                'slug' => $slug,
                'status' => Business::STATUS_ACTIVE,
            ]);
            $location = Location::withoutGlobalScopes()->create([
                'business_id' => $business->id,
                'name' => trim($validated['location_name']),
                'code' => 'UTAMA',
                'timezone_offset' => (int) config('pos.display_timezone_offset', 420),
                'is_active' => true,
            ]);
            app(TenantContext::class)->set($business, $location);

            app(SubscriptionService::class)->startTrial($business);
            BusinessSetting::create([
                'business_id' => $business->id,
                'name' => $business->name,
                'location_code' => $location->code,
            ]);
            InventoryLocation::create([
                'business_id' => $business->id,
                'location_id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
                'type' => 'store',
                'is_default' => true,
                'is_active' => true,
            ]);
            $this->createDefaultPaymentMethods($business->id);
            PosMachine::create([
                'business_id' => $business->id,
                'location_id' => $location->id,
                'name' => 'Mesin POS 01',
                'code' => 'POS-01',
                'is_active' => true,
            ]);

            return User::create([
                'business_id' => $business->id,
                'location_id' => $location->id,
                'name' => trim($validated['name']),
                'username' => $validated['username'],
                'email' => Str::lower($validated['email']),
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
                'password' => $validated['password'],
            ]);
        });
    }

    private function createDefaultPaymentMethods(int $businessId): void
    {
        foreach ([
            [PaymentMethod::CODE_CASH, 'Tunai', true, 1, []],
            [PaymentMethod::CODE_QRIS, 'QRIS', false, 2, [['key' => 'referensi', 'label' => 'Referensi', 'required' => true]]],
            [PaymentMethod::CODE_TRANSFER, 'Transfer', false, 3, [['key' => 'referensi', 'label' => 'Referensi', 'required' => true]]],
        ] as [$code, $name, $cashDrawer, $sortOrder, $fields]) {
            PaymentMethod::create([
                'business_id' => $businessId,
                'code' => $code,
                'name' => $name,
                'is_system' => true,
                'affects_cash_drawer' => $cashDrawer,
                'is_active' => true,
                'sort_order' => $sortOrder,
                'fields' => $fields,
            ]);
        }
    }
}
