<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Role::SLUGS as $slug => $name) {
            Role::query()->updateOrCreate(
                ['owner_id' => null, 'slug' => $slug],
                ['name' => $name],
            );
        }

        $permissionIds = [];
        foreach (Permission::ACTIONS as $group => $actions) {
            foreach ($actions as $action) {
                $permission = Permission::query()->updateOrCreate(
                    ['group' => $group, 'action' => $action],
                );
                $permissionIds[] = $permission->id;
            }
        }

        $stalePermissions = Permission::query();
        if ($permissionIds !== []) {
            $stalePermissions->whereNotIn('id', $permissionIds);
        }
        $stalePermissions->delete();

        $permissionIds = Permission::query()->pluck('id');

        Role::query()->whereNull('owner_id')->each(function (Role $role) use ($permissionIds) {
            $role->permissions()->syncWithoutDetaching($permissionIds);
        });
    }
}
