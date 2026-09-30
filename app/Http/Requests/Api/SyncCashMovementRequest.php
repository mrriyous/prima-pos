<?php

namespace App\Http\Requests\Api;

use App\Models\CashMovement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncCashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_movement_id' => ['required', 'uuid'],
            'type' => ['required', Rule::in([CashMovement::TYPE_CASH_IN, CashMovement::TYPE_CASH_OUT])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'reason' => ['required', 'string', 'max:255'],
            'occurred_at' => ['required', 'date'],
        ];
    }

    public function attributes(): array
    {
        return ['type' => 'jenis kas', 'amount' => 'jumlah', 'reason' => 'keterangan'];
    }
}
