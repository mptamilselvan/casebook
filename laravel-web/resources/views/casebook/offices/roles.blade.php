@extends('layouts.casebook', ['title' => 'Roles'])

@section('content')
@include('casebook.partials.frame-open')
@php
    $fieldClass = 'w-full bg-white border border-teal-200 rounded-lg p-3 text-sm outline-none focus:border-teal-600';
@endphp
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.show', $office)" :label="$office->name" />
        <h1 class="text-2xl font-bold mt-2">Roles</h1>

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif

        @if ($canPromote)
            <section class="mt-8 rounded-2xl border border-teal-200 overflow-hidden shadow-sm" style="background:linear-gradient(165deg,#F0FDFA 0%,#FFFFFF 55%)">
                <div class="px-5 py-4 flex items-center gap-3">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl text-white shadow-sm" style="background:linear-gradient(145deg,#14B8A6,#0F766E)">
                        <x-icon name="users" class="w-5 h-5" />
                    </span>
                    <div>
                        <h2 class="text-lg font-bold" style="color:#0F766E">Promote users</h2>
                        <p class="text-xs text-teal-800/70 mt-0.5">Update the office role for a joined user.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('offices.promote', $office) }}" class="p-5 space-y-4">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="promote-user" class="block text-xs font-semibold mb-1" style="color:#0F766E">Office user</label>
                            <select id="promote-user" name="user_id" required class="{{ $fieldClass }}">
                                <option value="">Select user</option>
                                @foreach ($promoteUsers as $promoteUser)
                                    @php
                                        $promoteName = trim((string) ($promoteUser['name'] ?? ''));
                                        $promoteLabel = $promoteName !== ''
                                            ? $promoteName.' ('.$promoteUser['email'].')'
                                            : $promoteUser['email'];
                                    @endphp
                                    <option value="{{ $promoteUser['id'] }}" @selected((string) old('user_id') === (string) $promoteUser['id'])>
                                        {{ $promoteLabel }}{{ filled($promoteUser['role'] ?? null) ? ' · '.$promoteUser['role'] : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('user_id')
                                <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="promote-role" class="block text-xs font-semibold mb-1" style="color:#0F766E">Role</label>
                            <select id="promote-role" name="role" required class="{{ $fieldClass }}">
                                <option value="">Select role</option>
                                @foreach ($promoteRoles as $slug => $label)
                                    <option value="{{ $slug }}" @selected(old('role') === $slug)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('role')
                                <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90" style="background:linear-gradient(145deg,#14B8A6,#0F766E)">
                        <x-icon name="check" class="w-4 h-4" />
                        Promote
                    </button>
                </form>
            </section>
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
