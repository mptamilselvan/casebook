@extends('admin.layout', ['title' => 'State Management'])

@section('admin')
<div class="flex items-start justify-between gap-4">
    <div>
        <h2 class="text-2xl font-bold">State Management</h2>
        <p class="mt-1 text-sm text-gray-500">
            @if ($states->total() === 0)
                No states
            @else
                Showing {{ $states->firstItem() }}–{{ $states->lastItem() }} of {{ $states->total() }}
            @endif
        </p>
    </div>
    <details class="relative shrink-0" @if ($errors->has('name') && ! session('editing_state_id')) open @endif>
        <summary class="cursor-pointer list-none rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500">Add state</summary>
        <form method="POST" action="{{ route('admin.states.store') }}" class="absolute right-0 z-10 mt-2 w-72 rounded-xl border border-gray-200 bg-white p-4 shadow-lg">
            @csrf
            <label for="new-state-name" class="block text-xs font-semibold text-gray-600">State name</label>
            <input id="new-state-name" type="text" name="name" value="{{ old('name') }}" required maxlength="255" class="mt-1 w-full rounded-lg border border-gray-300 bg-white p-3 text-sm text-gray-800 outline-none focus:border-blue-500">
            <button type="submit" class="mt-3 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-500">Save state</button>
        </form>
    </details>
</div>

@if (session('status'))
    <p class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
@endif
@error('name')
    <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</p>
@enderror
@error('state')
    <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ $message }}</p>
@enderror

<form method="GET" action="{{ route('admin.states.index') }}" class="mt-6 flex items-center gap-2">
    <input type="search" name="search" value="{{ $search }}" placeholder="Search states" class="min-w-0 max-w-sm flex-1 rounded-lg border border-gray-300 bg-white p-3 text-sm text-gray-800 outline-none focus:border-blue-500">
    <button type="submit" class="shrink-0 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-500">Search</button>
    @if ($search !== '')
        <a href="{{ route('admin.states.index') }}" class="text-sm font-semibold text-gray-600 hover:text-gray-900">Clear</a>
    @endif
</form>

<div class="mt-6 overflow-x-auto rounded-2xl border border-gray-200">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-left text-gray-500">
            <tr>
                <th class="px-4 py-3 font-semibold">State</th>
                <th class="px-4 py-3 font-semibold">Districts</th>
                <th class="px-4 py-3 font-semibold">Courts</th>
                <th class="px-4 py-3 font-semibold">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($states as $state)
                <tr class="border-t border-gray-200">
                    <td class="px-4 py-3 font-semibold text-gray-800">
                        <details @if ((int) session('editing_state_id') === $state->id) open @endif>
                            <summary class="cursor-pointer list-none">{{ $state->name }} <span class="ml-1 text-xs font-normal text-blue-700">Edit</span></summary>
                            <form method="POST" action="{{ route('admin.states.update', $state) }}" class="mt-2 flex max-w-md items-center gap-2">
                                @csrf
                                @method('PUT')
                                <input type="text" name="name" value="{{ (int) session('editing_state_id') === $state->id ? old('name', $state->name) : $state->name }}" required maxlength="255" aria-label="State name" class="min-w-0 flex-1 rounded-lg border border-gray-300 bg-white p-2 text-sm font-normal text-gray-800 outline-none focus:border-blue-500">
                                <button type="submit" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-500">Save</button>
                            </form>
                        </details>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $state->districts_count }}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $state->courts_count }}</td>
                    <td class="whitespace-nowrap px-4 py-3">
                        <form method="POST" action="{{ route('admin.states.destroy', $state) }}" onsubmit="return confirm('Delete this state?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-lg border border-red-200 px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-50">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr class="border-t border-gray-200">
                    <td colspan="4" class="px-4 py-8 text-center text-gray-500">No states match that search.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if ($states->hasPages())
    <nav class="mt-4 flex items-center justify-between gap-3 text-sm">
        @if ($states->onFirstPage())
            <span class="font-semibold text-gray-400">Previous</span>
        @else
            <a href="{{ $states->previousPageUrl() }}" class="font-semibold text-gray-700 hover:text-gray-900">Previous</a>
        @endif
        <span class="text-gray-500">Page {{ $states->currentPage() }} of {{ $states->lastPage() }}</span>
        @if ($states->hasMorePages())
            <a href="{{ $states->nextPageUrl() }}" class="font-semibold text-gray-700 hover:text-gray-900">Next</a>
        @else
            <span class="font-semibold text-gray-400">Next</span>
        @endif
    </nav>
@endif
@endsection