@extends('layouts.casebook', ['title' => $title ?? 'Admin'])

@section('content')
<div class="min-h-full bg-white text-gray-800 flex">
    <aside class="w-72 bg-white border-r border-gray-200 flex flex-col shrink-0">
        <div class="p-4 flex items-center gap-3">
            <img src="{{ asset('images/casebook-logo.png') }}" alt="" class="w-9 h-9 object-contain">
            <div>
                <h1 class="font-bold text-lg leading-tight">Case Book</h1>
                <p class="text-sm text-gray-500">Superadmin</p>
            </div>
        </div>

        <nav class="flex-1 px-3 space-y-1">
            @foreach ([
                ['admin.dashboard', route('admin.dashboard'), 'database', 'Dashboard', request()->routeIs('admin.dashboard')],
                ['admin.users.index', route('admin.users.index'), 'users', 'Users Management', request()->routeIs('admin.users.*')],
                ['admin.plans.index', route('admin.plans.index'), 'indian-rupee', 'Plans & prices', request()->routeIs('admin.plans.*')],
                ['admin.roles.index', route('admin.roles.index'), 'users', 'Roles', request()->routeIs('admin.roles.*')],
                ['admin.permissions.index', route('admin.permissions.index'), 'list-todo', 'Permissions', request()->routeIs('admin.permissions.*')],
                ['admin.settings.edit', route('admin.settings.edit'), 'settings', 'Settings', request()->routeIs('admin.settings.*')],
            ] as [$route, $href, $icon, $label, $on])
                <a href="{{ $href }}" class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm font-semibold {{ $on ? 'text-white' : 'text-gray-600 hover:bg-gray-50' }}" @if ($on) style="background:#6523ee" @endif>
                    <x-icon name="{{ $icon }}" class="w-4 h-4" />
                    {{ $label }}
                </a>
            @endforeach
        </nav>

        <form method="POST" action="{{ route('admin.logout') }}" class="p-4 border-t border-gray-200">
            @csrf
            <button type="submit" class="w-full text-left px-3 py-2 rounded-lg text-sm font-semibold text-gray-600 hover:bg-gray-50">Sign out</button>
        </form>
    </aside>

    <main class="flex-1 min-w-0 px-8 py-8">
        @yield('admin')
    </main>
</div>
@endsection
