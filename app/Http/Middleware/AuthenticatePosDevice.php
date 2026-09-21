<?php

namespace App\Http\Middleware;

use App\Models\PosMachine;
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
        $machine = $machineCode === '' ? null : PosMachine::query()
            ->where('code', $machineCode)
            ->where('is_active', true)
            ->first();

        if (! $machine || ! $machine->device_token_hash || $plainToken === ''
            || ! hash_equals($machine->device_token_hash, hash('sha256', $plainToken))) {
            return new JsonResponse(['message' => 'Token perangkat atau nomor Mesin POS tidak valid.'], 401);
        }

        $request->attributes->set('pos_machine', $machine);

        if ($machine->device_last_used_at === null || $machine->device_last_used_at->lt(now()->subMinutes(5))) {
            $machine->forceFill(['device_last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
