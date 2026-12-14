<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PlatformMetric;
use App\Models\User;

/**
 * Everyone who reads the reports sees the figures; the analyst and the Head enter them.
 */
class PlatformMetricPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:MonthlyReport');
    }

    public function view(User $user, PlatformMetric $metric): bool
    {
        return $user->can('ViewAny:MonthlyReport');
    }

    public function create(User $user): bool
    {
        return $user->can('Manage:PlatformMetric');
    }

    public function update(User $user, PlatformMetric $metric): bool
    {
        return $user->can('Manage:PlatformMetric');
    }

    public function delete(User $user, PlatformMetric $metric): bool
    {
        return $user->can('Manage:PlatformMetric');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('Manage:PlatformMetric');
    }
}
