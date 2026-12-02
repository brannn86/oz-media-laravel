<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CrewMember;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class CrewMemberPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CrewMember');
    }

    public function view(AuthUser $authUser, CrewMember $crewMember): bool
    {
        return $authUser->can('View:CrewMember');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CrewMember');
    }

    public function update(AuthUser $authUser, CrewMember $crewMember): bool
    {
        return $authUser->can('Update:CrewMember');
    }

    public function delete(AuthUser $authUser, CrewMember $crewMember): bool
    {
        return $authUser->can('Delete:CrewMember');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:CrewMember');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:CrewMember');
    }
}
