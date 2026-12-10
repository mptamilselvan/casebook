<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')
            ->whereNotNull('owner_id')
            ->orderBy('id')
            ->get(['id', 'owner_id', 'slug'])
            ->each(function (object $role): void {
                $permissions = DB::table('owner_role_permission')
                    ->join('permissions', 'permissions.id', '=', 'owner_role_permission.permission_id')
                    ->where('owner_role_permission.owner_id', $role->owner_id)
                    ->where('owner_role_permission.role_id', $role->id)
                    ->get(['permissions.id as permission_id', 'permissions.group']);

                $rows = $permissions->map(fn (object $permission): array => [
                    'joined_user_id' => $role->owner_id,
                    'joined_office_role' => $role->slug,
                    'permission_id' => $permission->permission_id,
                    'group' => $permission->group,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all();

                foreach (array_chunk($rows, 100) as $chunk) {
                    DB::table('role_map')->insert($chunk);
                }
            });
    }

    public function down(): void {}
};
