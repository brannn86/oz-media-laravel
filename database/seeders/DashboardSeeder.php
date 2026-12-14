<?php

namespace Database\Seeders;

use App\Enums\AdminRole;
use App\Enums\DashboardRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotent: the Digital department and the team dashboard roles (DashboardRole).
 * Run after RolesAndPermissionsSeeder: php artisan db:seed --class=DashboardSeeder
 */
class DashboardSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Department::query()->firstOrCreate(['slug' => Department::DIGITAL], ['name' => 'Digital']);

        foreach (DashboardRole::allPermissions() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (DashboardRole::cases() as $dashboardRole) {
            Role::findOrCreate($dashboardRole->value, 'web')->syncPermissions($dashboardRole->permissions());
        }

        Role::findOrCreate(AdminRole::Dev->value, 'web')->givePermissionTo(DashboardRole::allPermissions());

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (app()->isLocal()) {
            $this->seedLocalUsers();
        }
    }

    /**
     * One account per dashboard role for trying it out locally (password: "password").
     */
    private function seedLocalUsers(): void
    {
        $digital = Department::query()->where('slug', Department::DIGITAL)->firstOrFail();

        foreach (DashboardRole::cases() as $role) {
            $user = User::query()->firstOrCreate(['email' => str_replace('_', '.', $role->value).'.test@ozmedianet.com'], [
                'name' => $role->getLabel().' Tester',
                'password' => 'password',
                'email_verified_at' => now(),
            ]);

            $user->syncRoles([$role->value]);
            $user->departments()->syncWithoutDetaching([$digital->id]);
        }
    }
}
