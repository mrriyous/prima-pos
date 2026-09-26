<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_TEAM) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $routeUser = $this->route('user');
        $staffId = $routeUser instanceof User ? $routeUser->getKey() : $routeUser;
        $businessId = $this->user()?->business_id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9]+$/', Rule::unique('users', 'username')->where(fn ($query) => $query->where('business_id', $businessId)->whereNull('deleted_at'))->ignore($staffId)],
            'email' => [Rule::requiredIf(fn () => $this->input('role') !== User::ROLE_CASHIER), 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staffId)],
            'role' => ['required', Rule::in([User::ROLE_CASHIER, User::ROLE_MANAGER, User::ROLE_ADMIN])],
            'location_id' => [
                'nullable', 'integer',
                Rule::exists('locations', 'id')->where(fn ($query) => $query->where('business_id', $businessId)->where('is_active', true)->whereNull('deleted_at')),
            ],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nama staf', 'username' => 'username', 'email' => 'email', 'role' => 'peran', 'location_id' => 'lokasi', 'is_active' => 'status akun'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'username.regex' => 'Username hanya boleh berisi huruf dan angka, tanpa spasi atau simbol.',
            'username.unique' => 'Username sudah digunakan oleh staf lain.',
        ];
    }
}
