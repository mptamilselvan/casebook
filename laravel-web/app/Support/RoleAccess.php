<?php

namespace App\Support;

use App\Enums\CaseMode;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RoleAccess
{
    /** @var array<string, array<string, array<string, bool>>> */
    private static array $cache = [];

    /**
     * @return array<string, array<string, bool>>
     */
    public static function map(?User $user): array
    {
        $blank = [];
        $allActions = collect(Permission::ACTIONS)->flatten()->unique();
        foreach (array_keys(Permission::GROUPS) as $group) {
            foreach ($allActions as $action) {
                $blank[$group][$action] = false;
            }
        }

        if ($user === null) {
            return $blank;
        }

        if ($user->isSuperAdmin()) {
            return self::allowAll();
        }

        $mode = CaseMode::current();
        $officeMode = $mode === CaseMode::Office;
        if (! $officeMode && $user->owner_id === null) {
            return self::allowAll();
        }

        if ($officeMode) {
            if ($user->joined_office_id === null) {
                return $blank;
            }
            $office = Office::query()->find($user->joined_office_id);
            if ($office === null) {
                return $blank;
            }
            $owner = User::query()->find($office->owner_id);
            $roleSlug = $user->joined_office_role ?: User::ROLE_MEMBER;
        } else {
            $owner = TeamDirectory::permissionOwner($user);
            $roleSlug = $user->role;
        }

        if ($owner === null) {
            return $blank;
        }

        $cacheKey = implode(':', [
            $user->id,
            $mode?->value ?? 'none',
            $owner->id,
            $roleSlug,
        ]);
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        TeamDirectory::ensurePermissionSet($owner);

        $roleId = Role::query()
            ->where('owner_id', $owner->id)
            ->where('slug', $roleSlug)
            ->value('id');
        if ($roleId === null) {
            return self::$cache[$cacheKey] = $blank;
        }

        if ($officeMode) {
            $granted = DB::table('role_map')
                ->join('permissions', 'permissions.id', '=', 'role_map.permission_id')
                ->where('role_map.joined_user_id', $owner->id)
                ->where('role_map.joined_office_role', $roleSlug)
                ->get(['permissions.group', 'permissions.action']);
        } else {
            $granted = DB::table('owner_role_permission')
                ->join('permissions', 'permissions.id', '=', 'owner_role_permission.permission_id')
                ->where('owner_role_permission.owner_id', $owner->id)
                ->where('owner_role_permission.role_id', $roleId)
                ->get(['permissions.group', 'permissions.action']);
        }

        foreach ($granted as $permission) {
            $blank[$permission->group][$permission->action] = true;
        }

        return self::$cache[$cacheKey] = $blank;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function allows(?User $user, string $group, string $action): bool
    {
        return (bool) (self::map($user)[$group][$action] ?? false);
    }

    public static function authorize(?User $user, string $group, string $action): void
    {
        abort_unless(self::allows($user, $group, $action), 403);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $checks
     */
    public static function authorizeAny(?User $user, array $checks): void
    {
        foreach ($checks as [$group, $action]) {
            if (self::allows($user, $group, $action)) {
                return;
            }
        }

        abort(403);
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private static function allowAll(): array
    {
        $map = [];
        $allActions = collect(Permission::ACTIONS)->flatten()->unique();
        foreach (array_keys(Permission::GROUPS) as $group) {
            foreach ($allActions as $action) {
                $map[$group][$action] = in_array($action, Permission::ACTIONS[$group] ?? [], true);
            }
        }

        return $map;
    }
}
