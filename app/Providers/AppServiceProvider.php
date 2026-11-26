<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureDevCommands();
        $this->configureRateLimiting();
    }

    /**
     * Limit the AI event planner per user: its endpoints call paid Gemini
     * and Google Places APIs. Venue photos get a looser limit because each
     * search shows several.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('event-planner', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('event-planner-covers', fn (Request $request) => Limit::perHour(15)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('event-planner-theme-images', fn (Request $request) => Limit::perHour(40)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('event-planner-photos', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        /**
         * Shown to users as a live checklist by PasswordRequirements.vue;
         */
        Password::defaults(function (): Password {
            $rule = Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols();

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });
    }

    /**
     * Run the scheduler and the Reverb WebSocket server alongside
     * `php artisan dev`'s other processes, so scheduled tasks (like event
     * reminders) and real-time event chat both work locally without a
     * separate terminal.
     */
    protected function configureDevCommands(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        DevCommands::artisan('schedule:work', 'schedule');
        DevCommands::artisan('reverb:start', 'reverb');

        // `artisan serve` strips the environment down to a short list. On
        // Windows that drops TEMP/TMP, so PHP's temp folder falls back to
        // C:\Windows, which isn't writable: every file upload then fails
        // with UPLOAD_ERR_NO_TMP_DIR, and large HTTP bodies can't spill to
        // disk. Keep the temp folder variables.
        ServeCommand::$passthroughVariables = array_values(array_unique([
            ...ServeCommand::$passthroughVariables,
            'TEMP',
            'TMP',
            'TMPDIR',
        ]));
    }
}
