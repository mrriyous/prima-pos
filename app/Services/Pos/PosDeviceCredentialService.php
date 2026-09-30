<?php

namespace App\Services\Pos;

use App\Models\CashierApiSession;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\Auth\AuthenticationRevocationService;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PosDeviceCredentialService
{
    /**
     * Binds a fresh device token to the first installation that presents it;
     * later calls from that installation are idempotent.
     */
    public function assign(string $plainToken, string $installationId): PosMachine
    {
        $tokenHash = hash('sha256', $plainToken);
        $installationHash = hash('sha256', $installationId);

        return DB::transaction(function () use ($tokenHash, $installationHash): PosMachine {
            $machine = PosMachine::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('device_token_hash', $tokenHash)
                ->where('is_active', true)
                ->with(['business', 'location'])
                ->lockForUpdate()
                ->first();

            if (! $machine) {
                throw new HttpResponseException(response()->json([
                    'code' => 'device_assignment_invalid',
                    'message' => 'Kode perangkat tidak valid atau sudah dicabut.',
                ], 401));
            }
            if (! $machine->business || ! app(SubscriptionService::class)->permitsPosOperations($machine->business)) {
                throw new HttpResponseException(response()->json([
                    'code' => 'subscription_required',
                    'message' => 'Masa trial atau langganan bisnis sudah berakhir. Hubungi admin bisnis.',
                ], 402));
            }
            if ($machine->device_installation_hash !== null
                && ! hash_equals($machine->device_installation_hash, $installationHash)) {
                throw new HttpResponseException(response()->json([
                    'code' => 'device_already_assigned',
                    'message' => 'Kode perangkat sudah digunakan pada perangkat lain.',
                ], 409));
            }

            if ($machine->device_installation_hash === null || $machine->device_assigned_at === null) {
                $machine->forceFill([
                    'device_installation_hash' => $machine->device_installation_hash ?? $installationHash,
                    'device_assigned_at' => now(),
                    'device_last_used_at' => now(),
                ])->save();
            }

            return $machine;
        });
    }

    public function rotate(User $actor, PosMachine $machine): string
    {
        return DB::transaction(function () use ($actor, $machine): string {
            $locked = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);
            if ($locked->device_token_hash) {
                app(AuthenticationRevocationService::class)->revokeMachine(
                    $locked,
                    'Akses perangkat Mesin POS diganti oleh admin.',
                    $actor,
                );
            }
            $plainToken = 'ppd_'.Str::random(48);

            $locked->update([
                'device_token_hash' => hash('sha256', $plainToken),
                'device_token_hint' => substr($plainToken, -8),
                'device_installation_hash' => null,
                'device_token_rotated_at' => now(),
                'device_token_expires_at' => null,
                'device_assigned_at' => null,
                'device_last_used_at' => null,
            ]);

            CashierApiSession::query()
                ->where('pos_machine_id', $locked->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            activity()->performedOn($locked)->causedBy($actor)->log('Token perangkat Mesin POS diganti');

            return $plainToken;
        });
    }

    public function revoke(User $actor, PosMachine $machine): void
    {
        DB::transaction(function () use ($actor, $machine): void {
            $locked = PosMachine::query()->lockForUpdate()->findOrFail($machine->id);
            app(AuthenticationRevocationService::class)->revokeMachine(
                $locked,
                'Akses perangkat Mesin POS dicabut oleh admin.',
                $actor,
            );
            $locked->update([
                'device_token_hash' => null,
                'device_token_hint' => null,
                'device_installation_hash' => null,
                'device_assigned_at' => null,
                'device_last_used_at' => null,
            ]);
            activity()->performedOn($locked)->causedBy($actor)->log('Akses perangkat Mesin POS dicabut');
        });
    }
}
