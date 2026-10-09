<?php

namespace App\Http\Middleware;

use App\Models\PosMachine;
use App\Services\Subscription\SubscriptionService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthenticatePosDevice
{
    /** Short device tokens can be guessed, and health answers for unassigned tokens, so failures are capped per IP. */
    private const MAX_FAILED_ATTEMPTS_PER_MINUTE = 30;

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $machineCode = strtoupper(trim((string) $request->header('X-POS-Machine')));
        $plainToken = trim((string) $request->header('X-Device-Token'));
        $installationId = trim((string) $request->header('X-Device-ID'));
        $isHealthCheck = $request->is('api/health');
        $missingCredentials = $plainToken === '' || $installationId === '' || (! $isHealthCheck && $machineCode === '');
        $throttleKey = 'pos-device-auth:'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_FAILED_ATTEMPTS_PER_MINUTE)) {
            return new JsonResponse([
                'code' => 'too_many_attempts',
                'message' => 'Terlalu banyak percobaan kode perangkat. Coba lagi dalam '.RateLimiter::availableIn($throttleKey).' detik.',
            ], 429);
        }

        $query = PosMachine::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('device_token_hash', PosMachine::hashDeviceToken($plainToken))
            ->where('is_active', true)
            ->with(['business', 'location']);

        if (! $isHealthCheck) {
            $query->where('code', $machineCode);
        }

        $machine = $missingCredentials ? null : $query->first();
        $acceptsUnassignedHealthCheck = $isHealthCheck
            && $machine instanceof PosMachine
            && $machine->device_installation_hash === null;
        $installationMatches = $machine instanceof PosMachine
            && $machine->device_installation_hash !== null
            && hash_equals($machine->device_installation_hash, hash('sha256', $installationId));

        if (! $machine || ! $machine->device_token_hash
            || (! $acceptsUnassignedHealthCheck && ! $installationMatches)) {
            RateLimiter::hit($throttleKey, 60);

            return new JsonResponse([
                'code' => 'device_assignment_invalid',
                'message' => 'Akses perangkat tidak valid. Masukkan kembali kode perangkat.',
            ], 401);
        }

        if (! $machine->business || ! app(SubscriptionService::class)->permitsPosOperations($machine->business)) {
            return new JsonResponse([
                'code' => 'subscription_required',
                'message' => 'Masa trial atau langganan bisnis sudah berakhir. Hubungi Administrator.',
            ], 402);
        }

        app(TenantContext::class)->set($machine->business, $machine->location);

        $request->attributes->set('pos_machine', $machine);

        if (! $acceptsUnassignedHealthCheck
            && ($machine->device_last_used_at === null || $machine->device_last_used_at->lt(now()->subMinutes(5)))) {
            $machine->forceFill(['device_last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
