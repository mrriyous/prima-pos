<?php

namespace App\Http\Requests\Api;

use App\Models\PosMachine;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CashierLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
            'pos_machine_number' => ['required', 'string', 'max:20'],
        ];
    }

    /**
     * The active cashier of this machine's store whose password matches and
     * who is allowed on this machine.
     *
     * @throws ValidationException
     */
    public function authenticate(PosMachine $machine): User
    {
        if (Str::upper((string) $this->validated('pos_machine_number')) !== $machine->code) {
            throw ValidationException::withMessages(['pos_machine_number' => 'Nomor Mesin POS tidak sesuai dengan token perangkat.']);
        }

        $user = User::query()
            ->withUsername((string) $this->validated('username'))
            ->where('location_id', $machine->location_id)
            ->withRole(User::ROLE_CASHIER)
            ->active()
            ->first();
        if (! $user || ! Hash::check((string) $this->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['username' => 'Username atau kata sandi tidak sesuai.']);
        }
        if (! $machine->allowsUser($user)) {
            throw ValidationException::withMessages(['username' => 'Akun ini tidak memiliki akses ke '.$machine->name.'. Hubungi admin toko.']);
        }

        return $user;
    }
}
