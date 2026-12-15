<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Production;
use App\Models\User;

/**
 * Productions follow the content permissions. The PIC Produksi may keep the schedule,
 * notes and archive link up to date (RACI: jadwal produksi R).
 */
class ProductionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:ContentItem');
    }

    public function view(User $user, Production $production): bool
    {
        return Production::query()->whereKey($production->getKey())->visibleTo($user)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('Create:ContentItem');
    }

    public function update(User $user, Production $production): bool
    {
        return $user->can('Update:ContentItem') || $production->pic_id === $user->id;
    }

    /** Its versions stay, unlinked. */
    public function delete(User $user, Production $production): bool
    {
        return $user->can('Delete:ContentItem');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('Delete:ContentItem');
    }
}
