@extends('layouts.casebook', ['title' => 'Roles'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.show', $office)" :label="$office->name" />
        <h1 class="text-2xl font-bold mt-2">Roles</h1>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif
        @error('role')
            <p class="mt-4 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3">{{ $message }}</p>
        @enderror
        @error('permissions')
            <p class="mt-4 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3">{{ $message }}</p>
        @enderror

        @if ($permissionRoles->isEmpty())
            <p class="mt-8 text-sm text-gray-500">No roles are available for this office.</p>
        @else
            <form method="GET" action="{{ route('offices.roles', $office) }}" class="mt-6 max-w-md">
                <label for="office-role" class="block text-sm font-semibold text-gray-700">Role</label>
                <select id="office-role" name="role" onchange="this.form.submit()" class="mt-1 w-full rounded-lg border border-gray-300 bg-white p-3 text-sm text-gray-800 outline-none focus:border-blue-500">
                    @foreach ($permissionRoles as $permissionRole)
                        <option value="{{ $permissionRole->slug }}" @selected($selectedRole?->is($permissionRole))>{{ $permissionRole->name }}</option>
                    @endforeach
                </select>
            </form>

            <form method="POST" action="{{ route('offices.roles.permissions', $office) }}" class="mt-6">
                @csrf
                @method('PUT')
                <input type="hidden" name="role" value="{{ $selectedRole->slug }}">
                <div class="mt-2 overflow-x-auto rounded-xl border border-gray-200">
                    <table class="w-full min-w-[34rem] text-sm">
                        <thead class="bg-gray-50 text-left text-gray-600">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Modules/Pages</th>
                                @foreach (collect(\App\Models\Permission::ACTIONS)->flatten()->unique() as $action)
                                    <th scope="col" class="px-4 py-3 text-center font-semibold">{{ ucfirst($action) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($permissionGroups as $group => $groupPermissions)
                                @php
                                    $groupLabel = \App\Models\Permission::GROUPS[$group] ?? $group;
                                    $permissionsByAction = $groupPermissions->keyBy('action');
                                @endphp
                                <tr class="border-t border-gray-200">
                                    <th scope="row" class="px-4 py-3 text-left font-semibold text-gray-800">{{ $groupLabel }}</th>
                                    @foreach (collect(\App\Models\Permission::ACTIONS)->flatten()->unique() as $action)
                                        @php($permission = $permissionsByAction->get($action))
                                        <td class="px-4 py-3 text-center">
                                            @if ($permission)
                                                <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($enabledPermissionIds->contains($permission->id)) @disabled(! $canManageRolePermissions) aria-label="{{ $groupLabel }} {{ $action }}" class="h-4 w-4 rounded border-gray-300 accent-emerald-600 focus:ring-emerald-500">
                                            @else
                                                <span class="text-gray-300" aria-hidden="true">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($canManageRolePermissions)
                    <button type="submit" class="mt-5 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500">Save permissions</button>
                @endif
            </form>
        @endif
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
@extends('layouts.casebook', ['title' => 'Roles'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.show', $office)" :label="$office->name" />
        <h1 class="text-2xl font-bold mt-2">Roles</h1>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif

        @forelse ($roles as $role)
            <article class="mt-8 border border-gray-200 rounded-2xl overflow-hidden">
                <div class="px-4 py-3 bg-gray-50 border-b border-gray-200">
                    <h2 class="font-bold">{{ $role['name'] }}</h2>
                    <p class="text-xs text-gray-500 mt-0.5">Assigned to {{ collect($role['people'])->implode(', ') }}</p>
                </div>
                <table class="w-full text-sm">
                    <thead class="text-left text-gray-500">
                        <tr>
                            <th class="px-4 py-3 font-semibold">Area</th>
                            <th class="px-4 py-3 font-semibold">Allowed</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($role['permissions'] as $permission)
                            <tr class="border-t border-gray-200">
                                <td class="px-4 py-3 font-semibold">{{ $permission['area'] }}</td>
                                <td class="px-4 py-3 text-gray-500">{{ $permission['allowed'] === [] ? 'None' : implode(', ', $permission['allowed']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </article>
        @empty
            <p class="mt-8 text-sm text-gray-500">No roles assigned yet.</p>
        @endforelse
    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
