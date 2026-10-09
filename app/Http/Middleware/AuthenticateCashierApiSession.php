<?php

namespace App\Http\Middleware;

use App\Models\CashierApiSession;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\Auth\AuthenticationRevocationService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCashierApiSession
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = trim((string) $request->bearerToken());
        $machine = $request->attributes->get('pos_machine');
        $session = $plainToken === '' ? null : CashierApiSession::query()
            ->with('cashier')
            ->where('token_hash', hash('sha256', $plainToken))
            ->first();

        if ($session && $session->revoked_at === null && $session->expires_at->isPast()) {
            $cashier = $session->cashier;
            if ($cashier instanceof User) {
                app(AuthenticationRevocationService::class)->revokeCashier(
                    $cashier,
                    'Sesi kasir sudah kedaluwarsa.',
                );
            }
        }

        $user = $session?->cashier;
        if (! $session || $session->revoked_at !== null || $session->expires_at->isPast() || ! $machine instanceof PosMachine
            || (int) $session->pos_machine_id !== (int) $machine->id
            || ! $user instanceof User || ! $user->is_active || $user->role !== User::ROLE_CASHIER) {
            return new JsonResponse([
                'code' => 'cashier_session_invalid',
                'message' => 'Sesi kasir tidak valid atau sudah berakhir.',
            ], 401);
        }

        // Activity logs resolve their causer from the auth guard, not the request.
        Auth::setUser($user);
        $request->setUserResolver(fn (): User => $user);
        $request->attributes->set('cashier_api_session', $session);

        if ($session->last_used_at === null || $session->last_used_at->lt(now()->subMinutes(5))) {
            $session->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
