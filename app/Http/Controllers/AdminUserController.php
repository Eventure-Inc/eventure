<?php

namespace App\Http\Controllers;

use App\Actions\Admin\CreateUser;
use App\Actions\Admin\DeleteUser;
use App\Actions\Admin\LockUser;
use App\Actions\Admin\UnlockUser;
use App\Actions\Admin\UpdateUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AdminUserController extends Controller
{
    private const PER_PAGE = 25;

    /**
     * Columns an admin is allowed to sort the user list by. `sort` is a
     * user-controlled query param, so it must be checked against this
     * whitelist before ever reaching `orderBy()`.
     *
     * @var array<int, string>
     */
    private const SORTABLE = ['first_name', 'last_name', 'email', 'is_admin', 'created_at'];

    /**
     * A searchable, sortable, paginated list of every user account.
     */
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();
        $sort = in_array($request->string('sort')->value(), self::SORTABLE, true)
            ? $request->string('sort')->value()
            : 'first_name';
        $direction = $request->string('direction')->value() === 'desc' ? 'desc' : 'asc';

        $users = User::query()
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->orderBy($sort, $direction)
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'firstName' => $user->first_name,
                'lastName' => $user->last_name,
                'displayName' => $user->display_name,
                'email' => $user->email,
                'phoneNumber' => $user->phone_number,
                'timezone' => $user->timezone,
                'isAdmin' => $user->is_admin,
                'isLocked' => $user->isLocked(),
                'emailVerifiedAt' => $user->email_verified_at?->toIso8601String(),
                'createdAt' => $user->created_at->toIso8601String(),
            ]);

        return Inertia::render('admin/Users', [
            'users' => $users,
            'filters' => [
                'search' => $search,
                'sort' => $sort,
                'direction' => $direction,
            ],
        ]);
    }

    /**
     * Create a new user account.
     */
    public function store(Request $request, CreateUser $action): RedirectResponse
    {
        $action->create($request->only([
            'first_name',
            'last_name',
            'display_name',
            'email',
            'phone_number',
            'timezone',
            'password',
            'password_confirmation',
            'is_admin',
            'email_verified',
        ]));

        return back()->with('status', 'User created.');
    }

    /**
     * Update a user's account details.
     */
    public function update(Request $request, User $user, UpdateUser $action): RedirectResponse
    {
        /** @var User $actingAdmin */
        $actingAdmin = $request->user();

        $action->update($actingAdmin, $user, $request->only([
            'first_name',
            'last_name',
            'display_name',
            'email',
            'phone_number',
            'timezone',
            'is_admin',
            'email_verified',
        ]));

        return back()->with('status', 'User updated.');
    }

    /**
     * Delete a user's account.
     */
    public function destroy(User $user, DeleteUser $action): RedirectResponse
    {
        Gate::authorize('delete', $user);

        $action->delete($user);

        return back()->with('status', 'User deleted.');
    }

    /**
     * Lock a user's account.
     */
    public function lock(User $user, LockUser $action): RedirectResponse
    {
        Gate::authorize('lock', $user);

        $action->lock($user);

        return back()->with('status', 'User locked.');
    }

    /**
     * Unlock a user's account.
     */
    public function unlock(User $user, UnlockUser $action): RedirectResponse
    {
        Gate::authorize('lock', $user);

        $action->unlock($user);

        return back()->with('status', 'User unlocked.');
    }
}
