<?php

namespace App\Http\Responses;

use App\Models\User;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request)
    {
        $user = $request->user();
        $home = $user instanceof User && $user->business_id === null
            ? route('onboarding.show', absolute: false)
            : route('dashboard', absolute: false);

        return redirect()->intended($home);
    }
}
