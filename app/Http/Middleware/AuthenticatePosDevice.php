<?php

namespace App\Http\Middleware;

use App\Models\PosMachine;
use App\Services\Auth\AuthenticationRevocationService;
use App\Services\Subscription\SubscriptionService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticatePosDevice
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $machineCode = strtoupper(trim((string) $request->header('X-POS-Machine')));
        $plainToken = trim((string) $request->header('X-Device-Token'));
        $installationId = trim((string) $request->header('X-Device-ID'));
        $machine = $machineCode === '' || $plainToken === '' ? null : PosMachine::withoutGlobalScopes()
            ->where('code', $machineCode)
            ->where('device_token_hash', hash('sha256', $plainToken))
            ->where('is_active', true)
            ->with(['business', 'location'])
            ->first();

        if (! $machine || ! $machine->device_token_hash || $installationId === ''
            || $machine->device_installation_hash === null
            || ! hash_equals($machine->device_installation_hash, hash('sha256', $installationId))) {
            return new JsonResponse([
                'code' => 'device_assignment_invalid',
                'message' => 'Akses perangkat tidak valid. Masukkan kembali kode perangkat.',
            ], 401);
        }

        if ($machine->device_token_expires_at === null || $machine->device_token_expires_at->isPast()) {
            app(AuthenticationRevocationService::class)->revokeMachine(
                $machine,
                'Akses perangkat Mesin POS sudah kedaluwarsa.',
            );

            return new JsonResponse([
                'code' => 'device_assignment_expired',
                'message' => 'Akses perangkat sudah kedaluwarsa. Hubungi admin toko.',
            ], 401);
        }

        if (! $machine->business || ! app(SubscriptionService::class)->permitsPosOperations($machine->business)) {
            return new JsonResponse([
                'code' => 'subscription_required',
                'message' => 'Masa trial atau langganan bisnis sudah berakhir. Hubungi admin bisnis.',
            ], 402);
        }

        app(TenantContext::class)->set($machine->business, $machine->location);

        $request->attributes->set('pos_machine', $machine);

        if ($machine->device_last_used_at === null || $machine->device_last_used_at->lt(now()->subMinutes(5))) {
            $machine->forceFill(['device_last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
