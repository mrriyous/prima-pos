<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\LoginResponse;
use App\Models\PosMachine;
use App\Models\User;
use App\Services\CashierSessionService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureAuthentication();
    }

    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request) {
            $query = User::query()
                ->whereRaw('LOWER(username) = ?', [Str::lower((string) $request->input('username'))])
                ->where('is_active', true);

            if ($request->string('portal')->toString() === 'cashier') {
                $query->where('role', User::ROLE_CASHIER);
            } else {
                $query->whereIn('role', [User::ROLE_MANAGER, User::ROLE_ADMIN]);
            }

            $user = $query->first();

            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if ($request->string('portal')->toString() !== 'cashier') {
                $request->session()->forget(['pos_machine_id', 'pos_machine_code']);

                return $user;
            }

            $machineCode = Str::upper(trim((string) $request->input('pos_machine_code')));
            if ($machineCode === '') {
                throw ValidationException::withMessages([
                    'pos_machine_code' => 'Nomor Mesin POS wajib diisi.',
                ]);
            }

            $machine = PosMachine::query()
                ->where('code', $machineCode)
                ->where('is_active', true)
                ->first();

            if (! $machine) {
                throw ValidationException::withMessages([
                    'pos_machine_code' => 'Mesin POS tidak ditemukan atau sedang nonaktif.',
                ]);
            }

            app(CashierSessionService::class)->assertCanLogin($user, $machine);

            $request->session()->put([
                'pos_machine_id' => $machine->id,
                'pos_machine_code' => $machine->code,
            ]);

            return $user;
        });
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'initialPortal' => $request->old('portal') === 'cashier' ? 'cashier' : 'management',
            'username' => $request->old('username', ''),
            'posMachineCode' => $request->old('pos_machine_code', ''),
            'posMachines' => PosMachine::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['code', 'name']),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/Register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
