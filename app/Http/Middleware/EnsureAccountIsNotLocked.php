<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsNotLocked
{
    /**
     * Sign out anyone whose account an admin has locked, so a lock takes
     * effect straight away rather than only at their next login. Skipped
     * while an admin is impersonating, so an admin can still look into a
     * locked account.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isLocked() || $request->session()->has('impersonator_id')) {
            return $next($request);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => __('This account has been locked. Contact an administrator for help.'),
        ]);
    }
}
