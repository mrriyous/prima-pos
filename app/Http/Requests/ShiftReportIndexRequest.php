<?php

namespace App\Http\Requests;

use App\Models\CashierShift;
use App\Models\Location;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShiftReportIndexRequest extends FormRequest
{
    /** @var Collection<int, Location>|null */
    private ?Collection $locations = null;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([CashierShift::STATUS_OPEN, CashierShift::STATUS_CLOSED])],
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

    /** @return array{search: string|null, status: string|null, location_id: int|null, from: string|null, to: string|null} */
    public function filters(): array
    {
        $locationId = $this->validated('location_id');
        $locationId = $locationId !== null && $this->locations()->contains('id', (int) $locationId) ? (int) $locationId : null;

        return [
            'search' => $this->validated('search'),
            'status' => $this->validated('status'),
            'location_id' => $locationId,
            'from' => $this->validated('from'),
            'to' => $this->validated('to'),
        ];
    }
}
