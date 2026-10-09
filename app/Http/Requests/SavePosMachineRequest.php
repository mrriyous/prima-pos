<?php

namespace App\Http\Requests;

use App\Models\PosMachine;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SavePosMachineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_POS_MACHINES) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $pin = trim((string) $this->input('supervisor_pin'));

        $this->merge([
            'code' => Str::upper(trim((string) $this->input('code'))),
            'name' => trim((string) $this->input('name')),
            'supervisor_pin' => $pin === '' ? null : $pin,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $routeMachine = $this->route('pos_machine');
        $machineId = $routeMachine instanceof PosMachine ? $routeMachine->getKey() : $routeMachine;
        $businessId = $this->user()?->business_id;
        $hasPin = $routeMachine instanceof PosMachine && $routeMachine->has_supervisor_pin;

        return [
            'name' => ['required', 'string', 'max:255'],
            'supervisor_pin' => [Rule::requiredIf(! $hasPin), 'nullable', 'digits:6'],
            'location_id' => [
                'nullable', 'integer',
                Rule::exists('locations', 'id')->where(fn ($query) => $query
                    ->where('business_id', $businessId)
                    ->where('is_active', true)
                    ->whereNull('deleted_at')),
            ],
            'code' => [
                'required',
                'string',
                'min:2',
                'max:20',
                'regex:/^[A-Z0-9._-]+$/',
                Rule::unique('pos_machines', 'code')->where(fn ($query) => $query
                    ->where('business_id', $businessId)
                    ->whereNull('deleted_at'))->ignore($machineId),
            ],
            'assigned_users_only' => ['sometimes', 'boolean'],
            'user_ids' => [
                Rule::excludeIf(! $this->boolean('assigned_users_only')),
                'required', 'array', 'min:1',
            ],
            'user_ids.*' => ['integer', 'distinct'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama mesin',
            'code' => 'kode mesin',
            'location_id' => 'lokasi',
            'supervisor_pin' => 'PIN Supervisor',
            'user_ids' => 'kasir',
            'user_ids.*' => 'kasir',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'supervisor_pin.required' => 'Masukkan PIN Supervisor 6 angka.',
            'supervisor_pin.digits' => 'PIN Supervisor harus 6 angka.',
            'user_ids.required' => 'Pilih minimal satu kasir yang boleh memakai mesin ini.',
            'user_ids.min' => 'Pilih minimal satu kasir yang boleh memakai mesin ini.',
        ];
    }

    /**
     * @return array{name: string, code: string, supervisor_pin: string|null, location_id: int|null, assigned_users_only: bool, user_ids: list<int>}
     */
    public function machineData(): array
    {
        $locationId = $this->validated('location_id');
        $pin = $this->validated('supervisor_pin');

        return [
            'name' => (string) $this->validated('name'),
            'code' => (string) $this->validated('code'),
            'supervisor_pin' => $pin === null ? null : (string) $pin,
            'location_id' => $locationId === null ? null : (int) $locationId,
            'assigned_users_only' => $this->boolean('assigned_users_only'),
            'user_ids' => array_values(array_map('intval', (array) $this->validated('user_ids', []))),
        ];
    }
}
