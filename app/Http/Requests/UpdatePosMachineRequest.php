<?php

namespace App\Http\Requests;

use App\Models\PosMachine;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdatePosMachineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_POS_MACHINES) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => Str::upper(trim((string) $this->input('code'))),
            'name' => trim((string) $this->input('name')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $routeMachine = $this->route('pos_machine');
        $machineId = $routeMachine instanceof PosMachine ? $routeMachine->getKey() : $routeMachine;

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'min:2', 'max:20', 'regex:/^[A-Z0-9._-]+$/', Rule::unique('pos_machines', 'code')->ignore($machineId)],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nama mesin', 'code' => 'nomor mesin', 'is_active' => 'status mesin'];
    }
}
