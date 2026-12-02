<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AboutCard;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class AboutCardPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:AboutCard');
    }

    public function view(AuthUser $authUser, AboutCard $aboutCard): bool
    {
        return $authUser->can('View:AboutCard');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:AboutCard');
    }

    public function update(AuthUser $authUser, AboutCard $aboutCard): bool
    {
        return $authUser->can('Update:AboutCard');
    }

    public function delete(AuthUser $authUser, AboutCard $aboutCard): bool
    {
        return $authUser->can('Delete:AboutCard');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:AboutCard');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:AboutCard');
    }
}
