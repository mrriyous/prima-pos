<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Requests\StoreOnboardingRequest;
use App\Models\Business;
use App\Services\Business\StoreSetupService;
use App\Services\Subscription\SubscriptionService;
use App\Support\StoreTimezone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateUserCommand extends Command
{
    protected $signature = 'user:create {--seats=2 : Active POS machine seats}';

    protected $description = 'Create an administrator with a business and an active subscription';

    public function handle(CreateNewUser $creator, StoreSetupService $setup, SubscriptionService $subscriptions): int
    {
        $name = (string) $this->ask('Name');
        $email = (string) $this->ask('Email');
        $password = (string) $this->secret('Password');

        $store = [
            'business_name' => trim((string) $this->ask('Business name')),
            'location_name' => trim((string) $this->ask('Location name')),
            'location_code' => Str::upper(trim((string) $this->ask('Location code (receipt prefix)'))),
            'address' => trim((string) $this->ask('Address')),
            'city' => trim((string) $this->ask('City')),
            'zip_code' => trim((string) $this->ask('Zip code')),
            'country' => trim((string) $this->ask('Country', 'Indonesia')),
        ];
        $timezone = $this->choice('Timezone', StoreTimezone::labels(), StoreTimezone::JAKARTA);
        $store['timezone'] = is_string($timezone) ? $timezone : '';
        $seats = max(1, (int) $this->option('seats'));

        try {
            $business = DB::transaction(function () use ($creator, $setup, $subscriptions, $name, $email, $password, $store, $seats): Business {
                $user = $creator->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'password_confirmation' => $password,
                ], requirePhone: false);

                $onboarding = new StoreOnboardingRequest;
                Validator::make($store, $onboarding->rules(), $onboarding->messages(), $onboarding->attributes())->validate();

                $business = $setup->provision($user, $store);
                $subscriptions->activateManually($business, $seats);

                return $business;
            });
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->components->error($message);
                }
            }

            return self::FAILURE;
        }

        $this->components->info("Administrator created for {$business->name} with an active {$seats}-seat subscription.");

        return self::SUCCESS;
    }
}
