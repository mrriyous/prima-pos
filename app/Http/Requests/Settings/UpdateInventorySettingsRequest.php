<?php

namespace App\Http\Requests\Settings;

use App\Models\InventoryCostingPolicy;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInventorySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Access::MANAGE_STORE) ?? false;
    }

    public function rules(): array
    {
        return ['method' => ['required', Rule::in(InventoryCostingPolicy::METHODS)]];
    }

    public function attributes(): array
    {
        return ['method' => 'metode HPP'];
    }
}
