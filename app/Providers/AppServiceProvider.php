<?php

namespace App\Providers;

use App\Models\PosMachine;
use App\Models\User;
use App\Services\Pos\CashierSessionService;
use App\Services\TimezoneService;
use App\Support\Access;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TimezoneService::class, fn (): TimezoneService => new TimezoneService);
        $this->app->scoped(TenantContext::class, fn (): TenantContext => new TenantContext);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        foreach (Access::all() as $ability) {
            Gate::define($ability, fn (User $user): bool => Access::allows($user, $ability));
        }

        Event::listen(Login::class, function (Login $event): void {
            $user = $event->user;
            if (! $user instanceof User || $user->role !== User::ROLE_CASHIER) {
                return;
            }

            $machineId = request()->session()->get('pos_machine_id');
            $machine = $machineId ? PosMachine::query()->find($machineId) : null;
            if (! $machine instanceof PosMachine) {
                return;
            }

            app(CashierSessionService::class)->claim(
                $user,
                $machine,
                request()->session()->getId(),
            );
        });

        Event::listen(Logout::class, function (): void {
            $sessionId = request()->session()->getId();
            if ($sessionId === '') {
                return;
            }

            app(CashierSessionService::class)->release($sessionId);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        ServeCommand::macro('getHost', function () {
            return '0.0.0.0';
        });

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
            : null,
        );
    }
}
