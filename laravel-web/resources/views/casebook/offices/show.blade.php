@extends('layouts.casebook', ['title' => $office->name])

@section('content')
@include('casebook.partials.frame-open')
<div class="bg-white text-gray-800">
    <div class="p-6 max-w-6xl">
        <x-back-link :href="$canLeave ? route('cases.index') : route('offices.index')" :label="$canLeave ? 'Cases' : 'Back'" />
        <div class="mt-3 flex items-center justify-between gap-3">
            <h1 class="min-w-0 text-2xl font-bold truncate">{{ $office->name }}</h1>
            <div class="flex shrink-0 items-center gap-2">
                @if ($canLeave)
                    <form method="POST" action="{{ route('offices.leave', $office) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold text-white hover:opacity-90" style="background:#0F766E">
                            <x-icon name="arrow-left" class="w-4 h-4" />
                            Leave office
                        </button>
                    </form>
                @endif
                @if ($canEdit)
                    <a href="{{ route('offices.edit', $office) }}" class="text-sm font-semibold px-3 py-1.5 rounded-md hover:bg-gray-100" style="color:#0F766E">Edit</a>
                @endif
                @if ($canDelete)
                    <form method="POST" action="{{ route('offices.destroy', $office) }}" onsubmit="return confirm('Delete this office and its cases?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold text-white hover:opacity-90" style="background:#DC2626">
                            <x-icon name="trash" class="w-4 h-4" />
                            Delete office
                        </button>
                    </form>
                @endif
            </div>
        </div>
        @if (filled($office->office_unique_id))
            <div class="mt-2">
                <x-copyable :value="$office->office_unique_id" />
            </div>
        @endif
        @if (filled($office->city) || filled($office->address))
            <p class="mt-1 text-sm text-gray-500">{{ collect([$office->city, $office->address])->filter()->implode(', ') }}</p>
        @endif

        @if (session('status'))
            <p class="mt-6 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm px-4 py-3">{{ session('status') }}</p>
        @endif

        <div class="mt-6" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem">
            <div class="rounded-2xl border border-gray-200 bg-white p-6">
                <p class="text-sm text-gray-500">Total cases</p>
                <p class="text-3xl font-bold mt-2">{{ $caseCount }}</p>
            </div>
            <div class="rounded-2xl border border-gray-200 bg-white p-6">
                <p class="text-sm text-gray-500">Total members</p>
                <p class="text-3xl font-bold mt-2">{{ $memberCount }}</p>
            </div>
        </div>

    </div>
</div>
@include('casebook.partials.frame-close')
@endsection
