<?php

namespace App\Http\Requests\Settings;

use App\Models\Business;
use App\Services\Subscription\SubscriptionService;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;

class SubscriptionSeatsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $minimum = max(1, app(SubscriptionService::class)->activeSeatCount($this->business()));

        return [
            'seat_quantity' => ['required', 'integer', 'min:'.$minimum, 'max:100'],
            'billing_cycle' => ['nullable', 'in:monthly,yearly'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'seat_quantity.min' => 'Jumlah mesin tidak boleh kurang dari mesin yang sudah ada.',
        ];
    }

    public function business(): Business
    {
        $business = app(TenantContext::class)->business();
        abort_unless($business instanceof Business, 403);

        return $business;
    }

    public function seatQuantity(): int
    {
        return $this->integer('seat_quantity');
    }

    public function billingCycle(): string
    {
        return $this->string('billing_cycle', SubscriptionService::BILLING_MONTHLY)->toString();
    }
}
