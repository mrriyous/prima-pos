<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Controllers\Controller;
use App\Services\Auth\EmailVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class RegisterController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/Register', [
            'countries' => config('countries', []),
        ]);
    }

    public function store(Request $request, EmailVerificationService $verifications, CreateNewUser $creator): JsonResponse
    {
        if (! filled($request->input('verification_code'))) {
            return $this->sendCode($request, $verifications);
        }

        return $this->complete($request, $verifications, $creator);
    }

    public function resend(Request $request, EmailVerificationService $verifications): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $verification = $verifications->send($data['name'], $data['email']);
        } catch (RuntimeException $exception) {
            return response()->json([
                'error' => true,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'error' => false,
            'email_verification_expires_at' => $verification->expires_at->toIso8601String(),
        ]);
    }

    private function sendCode(Request $request, EmailVerificationService $verifications): JsonResponse
    {
        try {
            $this->validatedRegistration($request);
        } catch (ValidationException $exception) {
            return response()->json([
                'error' => true,
                'errors' => $exception->errors(),
            ], 422);
        }

        try {
            $verification = $verifications->send((string) $request->input('name'), (string) $request->input('email'));
        } catch (RuntimeException $exception) {
            return response()->json([
                'error' => true,
                'message' => $exception->getMessage(),
            ], 422);
        }

        return response()->json([
            'error' => false,
            'email_verification_expires_at' => $verification->expires_at->toIso8601String(),
        ]);
    }

    private function complete(Request $request, EmailVerificationService $verifications, CreateNewUser $creator): JsonResponse
    {
        $result = $verifications->verify((string) $request->input('email'), (string) $request->input('verification_code'));
        if (! $result['success']) {
            return response()->json([
                'error' => true,
                'error_type' => $result['error'] ?? 'unknown',
                'message' => $result['message'] ?? 'Kode tidak sesuai.',
            ], 422);
        }

        try {
            $this->validatedRegistration($request);
            $user = $creator->create($request->all());
        } catch (ValidationException $exception) {
            return response()->json([
                'error' => true,
                'errors' => $exception->errors(),
            ], 422);
        }

        $verifications->markVerified($result['verification'], $user->id);
        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'error' => false,
            'redirect' => route('onboarding.show', absolute: false),
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedRegistration(Request $request): array
    {
        return validator($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->whereNull('deleted_at')],
            'phone' => ['required', 'string', 'regex:/^[0-9]{8,20}$/'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
            'terms' => ['accepted'],
        ], [
            'name.required' => 'Nama Lengkap wajib diisi.',
            'email.unique' => 'Email ini sudah dipakai.',
            'phone.required' => 'Nomor Telepon wajib diisi.',
            'phone.regex' => 'Nomor Telepon tidak valid.',
            'password.confirmed' => 'Konfirmasi Kata Sandi tidak sama.',
            'terms.accepted' => 'Setujui Syarat dan Ketentuan serta Kebijakan Privasi.',
        ])->validate();
    }
}
