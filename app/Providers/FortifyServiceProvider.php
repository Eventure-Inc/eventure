<?php

namespace App\Providers;

use App\Actions\Fortify\AuthenticateUser;
use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\EmailInvite;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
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
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::authenticateUsing(fn (Request $request) => app(AuthenticateUser::class)->authenticate($request));
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn (Request $request) => Inertia::render('auth/Register', [
            'referral' => $this->referralProp($request),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'token' => $request->route('token'),
            'email' => $request->query('email', ''),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        /*
         * Two temporary limits on login attempts, which run out by themselves
         * (accounts are only ever locked by an admin):
         *  - 5 per 5 minutes for one email from one IP address, against
         *    rapid guessing;
         *  - 20 per hour for one email from anywhere, against guessing
         *    spread across many IP addresses.
         */
        RateLimiter::for('login', function (Request $request) {
            $email = Str::transliterate(Str::lower((string) $request->input(Fortify::username())));

            return [
                Limit::perMinutes(5, 5)->by($email.'|'.$request->ip()),
                Limit::perHour(20)->by($email),
            ];
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });

        RateLimiter::for('connections-email', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });
    }

    /**
     * Describe the referral link that brought this guest to the registration
     * page, if any, so the register screen can show "X invited you" and, for
     * an email invite, lock in the address it was sent to.
     *
     * @return array{kind: string, inviterName: string, email?: string}|null
     */
    protected function referralProp(Request $request): ?array
    {
        $emailInviteId = $request->session()->get('referral_email_invite_id');

        if ($emailInviteId !== null) {
            $invite = EmailInvite::find((int) $emailInviteId);

            if ($invite !== null && ! $invite->isAccepted() && ! $invite->isExpired()) {
                return [
                    'kind' => 'email_invite',
                    'inviterName' => $invite->inviter->first_name,
                    'email' => $invite->email,
                ];
            }
        }

        $inviterId = $request->session()->get('referral_inviter_id');

        if ($inviterId !== null) {
            $inviter = User::find((int) $inviterId);

            if ($inviter !== null) {
                return [
                    'kind' => 'personal_link',
                    'inviterName' => $inviter->first_name,
                ];
            }
        }

        return null;
    }
}
