@extends('layouts.casebook', ['title' => 'Roles'])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="route('offices.show', $office)" :label="$office->name" />
        <h1 class="text-2xl font-bold mt-2">Roles</h1>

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
