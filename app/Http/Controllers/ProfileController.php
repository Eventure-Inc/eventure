<?php

namespace App\Http\Controllers;

use App\Actions\Profile\DeleteAccount;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the form for editing the user's profile.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Delete the authenticated user's account.
     */
    public function destroy(Request $request, DeleteAccount $deleteAccount): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $deleteAccount->ensurePasswordIsCorrect($user, $request->only('password'));

        // Log out before deleting: logging out saves the user model (to cycle
        // its remember token), and that save would resurrect the row if it
        // ran after delete() had already marked the model as not existing.
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $deleteAccount->delete($user);

        return redirect()->route('login')->with('status', 'Your account has been deleted.');
    }
}
