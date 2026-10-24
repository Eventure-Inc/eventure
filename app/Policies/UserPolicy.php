<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Whether the admin can impersonate this user. Not another admin (no
     * snooping on another admin's session), and not themselves.
     */
    public function impersonate(User $admin, User $target): bool
    {
        return ! $target->is_admin && ! $admin->is($target);
    }

    /**
     * Whether the admin can delete this user. Same guard as impersonation:
     * not another admin, and not themselves.
     */
    public function delete(User $admin, User $target): bool
    {
        return ! $target->is_admin && ! $admin->is($target);
    }

    /**
     * Whether the admin can lock or unlock this user. Same guard as
     * deletion: not another admin, and not themselves.
     */
    public function lock(User $admin, User $target): bool
    {
        return ! $target->is_admin && ! $admin->is($target);
    }
}
