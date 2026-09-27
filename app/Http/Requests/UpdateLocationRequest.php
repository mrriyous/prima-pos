<?php

namespace App\Http\Requests;

use App\Models\Location;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateLocationRequest extends StoreLocationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $location = $this->route('location');
        $locationId = $location instanceof Location ? $location->id : $location;
        $rules = parent::rules();
        $rules['code'] = collect($rules['code'])
            ->reject(fn (mixed $rule): bool => $rule instanceof Unique)
            ->push(Rule::unique('locations', 'code')
                ->where(fn ($query) => $query
                    ->where('business_id', $this->user()?->business_id)
                    ->whereNull('deleted_at'))
                ->ignore($locationId))
            ->values()
            ->all();

        return $rules;
    }
}
