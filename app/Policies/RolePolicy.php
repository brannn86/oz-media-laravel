<?php

namespace App\Policies;

use App\Enums\AdminRole;
use App\Models\User;
use Spatie\Permission\Models\Role;

/**
 * Only devs manage roles. They may create and delete custom roles, but the
 * built-in roles (App\Enums\AdminRole) are code identifiers and stay.
 *
 * Hand-written on purpose: RoleResource is excluded from Shield generation.
 */
class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isDev();
    }

    public function view(User $user, Role $role): bool
    {
        return $user->isDev();
    }

    public function update(User $user, Role $role): bool
    {
        return $user->isDev();
    }

    public function create(User $user): bool
    {
        return $user->isDev();
    }

    public function delete(User $user, Role $role): bool
    {
        return $user->isDev() && AdminRole::tryFrom($role->name) === null;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
