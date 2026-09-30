<?php

namespace App\Http\Requests\Api;

use App\Models\PosMachine;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RefundCashierSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'manager_username' => ['required', 'string', 'max:100'],
            'manager_password' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.disposition' => ['required', Rule::in(['sellable', 'damaged', 'expired', 'quarantine'])],
        ];
    }

    /**
     * The manager approving the refund at the counter: an admin, or staff of
     * this store, who may manage returns and typed the right password.
     *
     * @throws ValidationException
     */
    public function approvingManager(PosMachine $machine): User
    {
        $manager = User::query()
            ->withUsername((string) $this->validated('manager_username'))
            ->where(fn (Builder $query) => $query->where('role', User::ROLE_ADMIN)->orWhere('location_id', $machine->location_id))
            ->active()
            ->first();
        if (! $manager
            || ! Access::allows($manager, Access::MANAGE_RETURNS)
            || ! Hash::check((string) $this->validated('manager_password'), $manager->password)) {
            throw ValidationException::withMessages([
                'manager_username' => 'Persetujuan manager tidak berhasil. Periksa username dan kata sandi.',
            ]);
        }

        return $manager;
    }

    /** @return array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string}> */
    public function returnItems(): array
    {
        return $this->validated('items');
    }

    public function attributes(): array
    {
        return [
            'manager_username' => 'username manager',
            'manager_password' => 'kata sandi manager',
            'reason' => 'alasan pengembalian',
            'items' => 'barang yang dikembalikan',
            'items.*.quantity' => 'jumlah pengembalian',
            'items.*.disposition' => 'kondisi barang',
        ];
    }
}
