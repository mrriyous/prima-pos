<?php

namespace App\Http\Requests;

use App\Models\Location;
use App\Support\StoreTimezone;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class ReportRequest extends FormRequest
{
    /** @var Collection<int, Location>|null */
    private ?Collection $locations = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $timezone = app(TenantContext::class)->location()?->timezone ?? StoreTimezone::JAKARTA;
        $today = Carbon::now($timezone);

        $this->merge([
            'from' => $this->input('from', $today->copy()->startOfMonth()->toDateString()),
            'to' => $this->input('to', $today->toDateString()),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'location_id' => ['nullable', 'integer'],
        ];
    }

    /** @return Collection<int, Location> */
    public function locations(): Collection
    {
        return $this->locations ??= $this->user()->accessibleLocations();
    }

    /** @return array{from: string, to: string, location_id: int|null, location_ids: list<int>, location_label: string} */
    public function reportFilters(): array
    {
        $selected = $this->validated('location_id');
        $locationId = $selected !== null && $this->locations()->contains('id', (int) $selected)
            ? (int) $selected
            : null;
        $locations = $locationId === null
            ? $this->locations()
            : $this->locations()->where('id', $locationId)->values();

        return [
            'from' => (string) $this->validated('from'),
            'to' => (string) $this->validated('to'),
            'location_id' => $locationId,
            'location_ids' => array_values(array_map('intval', $locations->modelKeys())),
            'location_label' => $locationId === null
                ? 'Semua lokasi'
                : (string) $locations->first()?->name,
        ];
    }
}
