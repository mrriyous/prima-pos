<?php

namespace App\Http\Requests;

use App\Models\CashMovement;
use App\Models\Location;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CashMovementIndexRequest extends FormRequest
{
    /** @var Collection<int, Location>|null */
    private ?Collection $locations = null;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in([CashMovement::TYPE_CASH_IN, CashMovement::TYPE_CASH_OUT])],
            'location_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** @return Collection<int, Location> */
    public function locations(): Collection
    {
        return $this->locations ??= $this->user()->accessibleLocations();
    }

    /** @return array{search: string|null, type: string|null, location_id: int|null, from: string|null, to: string|null} */
    public function filters(): array
    {
        $locationId = $this->validated('location_id');
        $locationId = $locationId !== null && $this->locations()->contains('id', (int) $locationId) ? (int) $locationId : null;

        return [
            'search' => $this->validated('search'),
            'type' => $this->validated('type'),
            'location_id' => $locationId,
            'from' => $this->validated('from'),
            'to' => $this->validated('to'),
        ];
    }
}
