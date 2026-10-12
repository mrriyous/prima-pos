<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Create the owner account. The store is created later in onboarding.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input, bool $requirePhone = true): User
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->whereNull('deleted_at')],
            'phone' => [$requirePhone ? 'required' : 'nullable', 'string', 'regex:/^[0-9]{8,20}$/'],
            'password' => $this->passwordRules(),
        ], [
            'phone.regex' => 'Nomor telepon tidak valid.',
            'email.unique' => 'Email ini sudah dipakai.',
        ])->validate();

        return User::withoutEvents(function () use ($validated): User {
            $user = new User([
                'name' => trim($validated['name']),
                'username' => $this->usernameFromEmail($validated['email']),
                'email' => Str::lower($validated['email']),
                'phone' => $validated['phone'] ?? null,
                'role' => User::ROLE_ADMIN,
                'assigned_to_all_locations' => true,
                'is_active' => true,
                'password' => $validated['password'],
            ]);
            $user->email_verified_at = now();
            $user->save();

            return $user;
        });
    }

    private function usernameFromEmail(string $email): string
    {
        $local = Str::before(Str::lower($email), '@');
        $base = preg_replace('/[^a-z0-9]/', '', $local) ?: '';
        if (strlen($base) < 3) {
            $base = 'pemilik';
        }
        $base = substr($base, 0, 40);
        $username = $base;
        $suffix = 2;
        while (User::withTrashed()->where('username', $username)->exists()) {
            $username = $base.$suffix;
            $suffix++;
        }

        return $username;
    }
}
