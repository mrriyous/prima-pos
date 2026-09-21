<?php

namespace App\Http\Responses;

use App\Models\User;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request)
    {
        return redirect()->intended(
            $request->user()?->role === User::ROLE_CASHIER
                ? route('pos.index', absolute: false)
                : route('dashboard', absolute: false),
        );
    }
}
