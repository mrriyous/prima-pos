<?php

namespace App\Services\Auth;

use App\Mail\Auth\EmailVerificationCode;
use App\Models\EmailVerification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class EmailVerificationService
{
    public const MAX_ATTEMPTS = 5;

    public const LOCKOUT_MINUTES = 15;

    public const CODE_EXPIRY_MINUTES = 30;

    public function isLocked(string $email): bool
    {
        return $this->lockoutUntil($email) !== null;
    }

    public function lockoutUntil(string $email): ?Carbon
    {
        $verification = EmailVerification::query()
            ->where('email', $this->normalize($email))
            ->where('verified', false)
            ->whereNotNull('locked_until')
            ->latest('id')
            ->first();

        if (! $verification?->locked_until?->isFuture()) {
            return null;
        }

        return $verification->locked_until;
    }

    public function send(string $name, string $email): EmailVerification
    {
        $lockedUntil = $this->lockoutUntil($email);
        if ($lockedUntil !== null) {
            throw new RuntimeException('Terlalu banyak percobaan. Coba lagi '.$lockedUntil->diffForHumans().'.');
        }

        $verification = DB::transaction(function () use ($email): EmailVerification {
            $normalized = $this->normalize($email);
            EmailVerification::query()
                ->where('email', $normalized)
                ->where('verified', false)
                ->update(['deleted_at' => now()]);

            return EmailVerification::query()->create([
                'email' => $normalized,
                'verification_code' => $this->code(),
                'verified' => false,
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::CODE_EXPIRY_MINUTES),
                'email_type' => 'verification_code',
            ]);
        });

        Mail::to($verification->email)->send(new EmailVerificationCode($name, $verification->email, $verification->verification_code));

        return $verification;
    }

    /**
     * @return array{success: bool, error?: string, message?: string, verification?: EmailVerification}
     */
    public function verify(string $email, string $code): array
    {
        $lockedUntil = $this->lockoutUntil($email);
        if ($lockedUntil !== null) {
            return [
                'success' => false,
                'error' => 'locked',
                'message' => 'Terlalu banyak percobaan. Coba lagi '.$lockedUntil->diffForHumans().'.',
            ];
        }

        $verification = EmailVerification::query()
            ->where('email', $this->normalize($email))
            ->where('verified', false)
            ->latest('id')
            ->first();

        if ($verification === null) {
            return [
                'success' => false,
                'error' => 'not_found',
                'message' => 'Kode verifikasi tidak ditemukan. Kirim ulang kodenya.',
            ];
        }

        if ($verification->expires_at->isPast()) {
            return [
                'success' => false,
                'error' => 'expired',
                'message' => 'Kode sudah kedaluwarsa. Kirim ulang kodenya.',
            ];
        }

        if ($verification->verification_code !== trim($code)) {
            $verification->increment('attempts');
            if ($verification->attempts >= self::MAX_ATTEMPTS) {
                $verification->locked_until = now()->addMinutes(self::LOCKOUT_MINUTES);
                $verification->save();

                return [
                    'success' => false,
                    'error' => 'locked',
                    'message' => 'Terlalu banyak kode yang salah. Coba lagi dalam 15 menit.',
                ];
            }

            return [
                'success' => false,
                'error' => 'invalid',
                'message' => 'Kode tidak sesuai.',
            ];
        }

        return [
            'success' => true,
            'verification' => $verification,
        ];
    }

    public function markVerified(EmailVerification $verification, int $userId): void
    {
        $verification->forceFill([
            'verified' => true,
            'verified_at' => now(),
            'verified_user_id' => $userId,
        ])->save();
    }

    private function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function code(): string
    {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= random_int(0, 9);
        }

        return $code;
    }
}
